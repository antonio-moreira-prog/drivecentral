<?php

namespace App\Jobs;

use App\Enums\AccountStatus;
use App\Enums\OAuthStatus;
use App\Models\GoogleAccount;
use App\Models\OAuthSession;
use App\Services\Accounts\AccountConnector;
use App\Services\Accounts\AccountIdentity;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\RemotePaths;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conecta (ou reconecta) uma conta Google usando o fluxo OAuth oficial do Rclone.
 *
 *   Nova conta:  rclone config create gdriveNN drive scope=drive.file config_is_local=true
 *   Reconectar:  rclone config update gdriveNN config_refresh_token=true config_is_local=true
 *
 * O Rclone abre o servidor de callback em 127.0.0.1:53682, gera o link de
 * autorização (com `state` anti-CSRF), recebe o código do Google, troca pelo
 * token e grava o token diretamente no rclone.conf. O token NUNCA passa pelo
 * Laravel, pela saída padrão ou por logs (`--no-output`).
 *
 * Na reconexão, uma cópia do rclone.conf (ainda criptografado) é guardada
 * antes; se o usuário autorizar uma conta Google diferente, ou se algo falhar,
 * a cópia é restaurada - o remote antigo nunca é apagado.
 *
 * Roda na fila dedicada "oauth" (container próprio, único com a porta 53682
 * publicada em 127.0.0.1) para não bloquear uploads.
 */
class ConnectGoogleAccount implements ShouldQueue
{
    use Queueable;

    public const AUTH_URL_PATTERN = '#http://127\.0\.0\.1:53682/auth\?state=([A-Za-z0-9_\-]+)#';

    public int $tries = 1;

    public int $timeout;

    private ?string $configBackup = null;

    public function __construct(public string $sessionId)
    {
        $this->onQueue('oauth');
        $this->timeout = (int) config('drivecentral.oauth.timeout') + 120;
    }

    public function handle(RcloneRunner $rclone, AccountConnector $connector): void
    {
        $session = OAuthSession::query()->with('target')->find($this->sessionId);

        if (! $session || ! $session->status->isActive()) {
            return;
        }

        if ($session->isReconnect() && ! $session->target) {
            $this->markFailed($session, 'A conta a reconectar não existe mais.');

            return;
        }

        $proxy = null;
        $process = null;

        try {
            if ($session->isReconnect()) {
                $this->backupConfig();
            }

            $process = $rclone->start($this->rcloneArgs($session, $connector));

            $outcome = $this->waitForAuthorization($session, $process, $proxy);

            if ($outcome !== true) {
                $this->rollback($session, $rclone);

                return;
            }

            $result = $process->wait();

            if (! $result->successful()) {
                $this->rollback($session, $rclone);
                $this->markFailed($session, RcloneException::fromOutput($result->errorOutput(), $result->exitCode())->forStorage());

                return;
            }

            $session->forceFill(['status' => OAuthStatus::Verifying, 'auth_url' => null])->save();

            $session->isReconnect()
                ? $this->verifyReconnect($session, $rclone)
                : $this->registerAccount($session, $rclone, $connector);
        } catch (Throwable $e) {
            if ($process?->running()) {
                $this->terminate($process);
            }

            $this->rollback($session, $rclone);

            Log::error('Falha ao conectar conta Google', ['remote' => $session->remote_name, 'error' => get_class($e)]);

            $this->markFailed($session, $e instanceof RcloneException ? $e->forStorage() : 'Erro inesperado ao conectar a conta. Veja o diagnóstico.');
        } finally {
            if ($proxy?->running()) {
                $this->terminate($proxy);
            }

            $this->discardBackup();
        }
    }

    /**
     * @return list<string>
     */
    private function rcloneArgs(OAuthSession $session, AccountConnector $connector): array
    {
        if ($session->isReconnect()) {
            // Mantém o client_id gravado no remote (os arquivos criados com
            // drive.file pertencem a ele); renova o token e atualiza o escopo
            // (contas antigas ganham a permissão de listar para a busca).
            return [
                'config', 'update', $session->remote_name,
                'scope='.config('drivecentral.rclone.drive_scope'),
                'config_refresh_token=true',
                'config_is_local=true',
                '--no-output',
            ];
        }

        $args = [
            'config', 'create', $session->remote_name, 'drive',
            'scope='.config('drivecentral.rclone.drive_scope'),
            'config_is_local=true',
            '--no-output',
        ];

        if ($client = $connector->customClient()) {
            $args[] = 'client_id='.$client['id'];
            $args[] = 'client_secret='.$client['secret'];
        }

        return $args;
    }

    /**
     * Acompanha o Rclone até ele terminar. Ao surgir o link de autorização,
     * inicia o encaminhador filtrado (só aceita o `state` desta sessão) e só
     * então expõe o link ao navegador. Retorna false se a sessão foi
     * cancelada ou expirou (o processo é encerrado).
     */
    private function waitForAuthorization(OAuthSession $session, InvokedProcess $process, ?InvokedProcess &$proxy): bool
    {
        $deadline = $session->expires_at;

        while ($process->running()) {
            if ($session->auth_url === null
                && preg_match(self::AUTH_URL_PATTERN, $process->errorOutput(), $match) === 1) {
                if (config('drivecentral.oauth.forward')) {
                    $proxy = $this->startProxy($match[1], (int) max(30, now()->diffInSeconds($deadline)));
                }

                $session->forceFill(['status' => OAuthStatus::WaitingUser, 'auth_url' => $match[0]])->save();
            }

            if ($session->isCancelled()) {
                $this->terminate($process);

                return false;
            }

            if (now()->greaterThan($deadline)) {
                $this->terminate($process);
                $this->markFailed($session, 'Tempo esgotado aguardando a autorização do Google. Tente novamente.');

                return false;
            }

            Sleep::for(500)->milliseconds();
        }

        return true;
    }

    private function registerAccount(OAuthSession $session, RcloneRunner $rclone, AccountConnector $connector): void
    {
        // 1) Prova real de que o token funciona.
        $quota = $rclone->about($session->remote_name);

        // 2) Evita contar a mesma conta Google duas vezes (dobraria o espaço).
        $markers = app(AccountIdentity::class)->allMarkers($session->remote_name);

        $duplicate = GoogleAccount::query()->whereIn('uuid', $markers)->first();

        if ($duplicate) {
            $rclone->deleteRemote($session->remote_name);
            $this->markFailed($session, "Esta conta Google já está conectada como \"{$duplicate->label}\". Se ela estiver com erro, use \"Reconectar\" nela.");

            return;
        }

        $email = $rclone->userEmail($session->remote_name);

        if ($email && ($existing = GoogleAccount::query()->where('email', $email)->first())) {
            $rclone->deleteRemote($session->remote_name);
            $this->markFailed($session, "Esta conta Google já está conectada como \"{$existing->label}\".");

            return;
        }

        $account = GoogleAccount::query()->create([
            'uuid' => (string) Str::uuid(),
            'remote_name' => $session->remote_name,
            'label' => $session->label ?: ($email ?: 'Conta Google '.(GoogleAccount::query()->count() + 1)),
            'email' => $email,
            'client_kind' => $connector->customClient() ? 'custom' : 'rclone',
            'drive_scope' => (string) config('drivecentral.rclone.drive_scope'),
            'status' => AccountStatus::Connected,
        ]);

        $account->applyQuota($quota);

        // 3) Marcador de identidade (arquivo vazio) na pasta DriveCentral.
        $rclone->touch($session->remote_name, RemotePaths::marker($account->uuid));
        app(AccountIdentity::class)->fillEmail($account);

        $this->complete($session, $account);
    }

    /**
     * Reconexão: só aceita se a conta autorizada for a MESMA (o marcador de
     * identidade criado na primeira conexão precisa estar visível).
     */
    private function verifyReconnect(OAuthSession $session, RcloneRunner $rclone): void
    {
        /** @var GoogleAccount $account */
        $account = $session->target;

        $quota = $rclone->about($account->remote_name);

        if (! app(AccountIdentity::class)->verify($account)) {
            $this->restoreConfig();
            $this->markFailed($session, "A conta autorizada não é a conta \"{$account->label}\" (ou foi usado outro Client OAuth). Nada foi alterado: tente de novo escolhendo a conta correta no Google.");

            return;
        }

        $account->applyQuota($quota);
        $account->forceFill(['drive_scope' => (string) config('drivecentral.rclone.drive_scope')])->save();
        $this->configBackup = null; // sucesso: a cópia não é mais necessária

        $this->complete($session, $account);
    }

    private function complete(OAuthSession $session, GoogleAccount $account): void
    {
        $session->forceFill([
            'status' => OAuthStatus::Completed,
            'google_account_id' => $account->id,
            'error' => null,
        ])->save();

        // Monta o índice de busca em segundo plano (fila "index").
        IndexAccountFiles::queueFor($account);
    }

    /**
     * Desfaz o que o Rclone gravou: remove o remote novo, ou restaura a
     * configuração anterior na reconexão.
     */
    private function rollback(OAuthSession $session, RcloneRunner $rclone): void
    {
        if ($session->isReconnect()) {
            $this->restoreConfig();
        } else {
            $rclone->deleteRemote($session->remote_name);
        }
    }

    private function backupConfig(): void
    {
        $config = (string) config('drivecentral.rclone.config');

        if (! is_file($config)) {
            throw new RcloneException('A configuração do Rclone não foi encontrada.', 'remote_missing');
        }

        $backup = $config.'.reconnect.bak';

        if (! copy($config, $backup)) {
            throw new RcloneException('Não foi possível preparar a reconexão (cópia da configuração).', 'backup_failed');
        }

        @chmod($backup, 0600);
        $this->configBackup = $backup;
    }

    private function restoreConfig(): void
    {
        if ($this->configBackup && is_file($this->configBackup)) {
            copy($this->configBackup, (string) config('drivecentral.rclone.config'));
        }
    }

    private function discardBackup(): void
    {
        $backup = (string) config('drivecentral.rclone.config').'.reconnect.bak';

        if (is_file($backup)) {
            @unlink($backup);
        }

        $this->configBackup = null;
    }

    private function startProxy(string $state, int $seconds): InvokedProcess
    {
        // O Compose publica 127.0.0.1:53682 (Windows) -> 53683 (container).
        return Process::forever()->start([
            PHP_BINARY, base_path('artisan'), 'drivecentral:oauth-proxy',
            '--state='.$state,
            '--timeout='.$seconds,
        ]);
    }

    /**
     * SIGTERM (15). O contrato InvokedProcess expõe signal(); no Windows o
     * Symfony converte em encerramento do processo.
     */
    private function terminate(InvokedProcess $process): void
    {
        try {
            $process->signal(15);
        } catch (Throwable) {
            // processo já terminou
        }

        try {
            // Aguarda o fim para o sistema liberar o processo (sem zumbis).
            $process->wait();
        } catch (Throwable) {
            // encerrado por sinal: código de saída diferente de zero é esperado
        }
    }

    private function markFailed(OAuthSession $session, string $message): void
    {
        // Um cancelamento do usuário prevalece sobre o erro do processo encerrado.
        if ($session->isCancelled()) {
            return;
        }

        $session->forceFill([
            'status' => OAuthStatus::Failed,
            'auth_url' => null,
            'error' => mb_strimwidth($message, 0, 490, '…'),
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $session = OAuthSession::query()->find($this->sessionId);

        if ($session && $session->status->isActive()) {
            $this->markFailed($session, 'A conexão foi interrompida. Tente novamente.');
        }
    }
}
