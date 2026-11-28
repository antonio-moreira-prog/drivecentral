<?php

namespace App\Services\Accounts;

use App\Enums\OAuthStatus;
use App\Jobs\ConnectGoogleAccount;
use App\Models\GoogleAccount;
use App\Models\OAuthSession;
use App\Models\Setting;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Inicia e controla sessões de conexão de contas Google.
 *
 * Só existe UMA sessão ativa por vez: o callback do Rclone usa a porta fixa
 * 127.0.0.1:53682.
 */
class AccountConnector
{
    public const CLIENT_ID_KEY = 'google.client_id';

    public const CLIENT_SECRET_KEY = 'google.client_secret';

    public function __construct(private readonly RcloneRunner $rclone) {}

    /**
     * Inicia uma conexão nova, ou a reautorização de $target (mesmo remote).
     */
    public function begin(?string $label = null, ?GoogleAccount $target = null): OAuthSession
    {
        return Cache::lock('drivecentral:oauth:begin', 10)->block(5, function () use ($label, $target) {
            $this->expireStaleSessions();

            if (OAuthSession::query()->whereIn('status', OAuthStatus::activeValues())->exists()) {
                throw new RuntimeException('Já existe uma conexão de conta em andamento. Conclua ou cancele antes de iniciar outra.');
            }

            $session = OAuthSession::query()->create([
                'remote_name' => $target ? $target->remote_name : $this->nextRemoteName(),
                'label' => $target ? $target->label : $label,
                'target_account_id' => $target?->id,
                'status' => OAuthStatus::Starting,
                'expires_at' => now()->addSeconds((int) config('drivecentral.oauth.timeout')),
            ]);

            ConnectGoogleAccount::dispatch($session->id);

            return $session;
        });
    }

    public function cancel(OAuthSession $session): void
    {
        if ($session->status->isActive()) {
            $session->forceFill(['status' => OAuthStatus::Cancelled, 'error' => 'Cancelado pelo usuário.'])->save();
        }
    }

    public function expireStaleSessions(): void
    {
        OAuthSession::query()
            ->whereIn('status', OAuthStatus::activeValues())
            ->where('expires_at', '<', now()->subMinutes(2))
            ->update(['status' => OAuthStatus::Failed->value, 'error' => 'Tempo esgotado aguardando a autorização do Google.']);
    }

    /**
     * Próximo nome livre gdrive01 ... gdriveNN (nem no banco, nem no rclone.conf).
     */
    public function nextRemoteName(): string
    {
        $prefix = (string) config('drivecentral.rclone.remote_prefix');
        $max = (int) config('drivecentral.rclone.max_accounts');

        $used = GoogleAccount::query()->pluck('remote_name')->all();

        try {
            $used = [...$used, ...$this->rclone->listRemotes()];
        } catch (RcloneException) {
            // Se o rclone.conf ainda não existe, não há remotes.
        }

        for ($i = 1; $i <= $max; $i++) {
            $name = sprintf('%s%02d', $prefix, $i);

            if (! in_array($name, $used, true)) {
                return $name;
            }
        }

        throw new RuntimeException("O limite de {$max} contas Google foi atingido.");
    }

    /**
     * Client OAuth próprio do usuário (opcional). Sem ele, o Rclone usa o
     * client padrão dele (compartilhado e com limites de uso mais baixos).
     *
     * @return array{id: string, secret: string}|null
     */
    public function customClient(): ?array
    {
        $id = Setting::get(self::CLIENT_ID_KEY);
        $secret = Setting::get(self::CLIENT_SECRET_KEY);

        return $id && $secret ? ['id' => $id, 'secret' => $secret] : null;
    }
}
