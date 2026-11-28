<?php

namespace App\Services\Rclone;

use App\Services\Storage\RemotePaths;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;

/**
 * Único ponto do sistema que executa o Rclone.
 *
 * Regras de segurança:
 *  - comando sempre como array (executável + argumentos), nunca via shell;
 *  - nomes de remote e caminhos remotos passam por allowlist;
 *  - saída é higienizada antes de qualquer uso (tokens nunca vão para logs);
 *  - `--ask-password=false` impede que o Rclone trave pedindo senha.
 */
class RcloneRunner
{
    public const REMOTE_PATTERN = '/^gdrive\d{2}(?:tmp)?$/';

    /** Limites do Google Drive / sistema de arquivos para cada segmento. */
    public const MAX_SEGMENT_BYTES = 255;

    public const MAX_PATH_BYTES = 2048;

    public const MAX_DEPTH = 40;

    /**
     * @return list<string>
     */
    public function baseCommand(): array
    {
        $command = [
            (string) config('drivecentral.rclone.binary'),
            '--config', (string) config('drivecentral.rclone.config'),
            '--ask-password=false',
        ];

        $passwordFile = (string) config('drivecentral.rclone.password_file');

        if ($this->hasConfigPassword()) {
            // O Rclone executa este comando (sem shell) para ler a senha.
            $command[] = '--password-command';
            $command[] = 'cat '.$passwordFile;
        }

        return $command;
    }

    public function hasConfigPassword(): bool
    {
        $file = (string) config('drivecentral.rclone.password_file');

        return $file !== ''
            && DIRECTORY_SEPARATOR === '/'
            && ! str_contains($file, ' ')
            && is_file($file)
            && is_readable($file)
            && trim((string) file_get_contents($file)) !== '';
    }

    /**
     * Executa o Rclone e devolve o resultado (sem lançar exceção).
     *
     * @param  list<string>  $args
     */
    public function run(array $args, ?int $timeout = null): ProcessResult
    {
        return Process::timeout($timeout ?? (int) config('drivecentral.rclone.timeouts.quick'))
            ->env($this->environment())
            ->run([...$this->baseCommand(), ...$args]);
    }

    /**
     * Executa e lança RcloneException amigável em caso de falha.
     *
     * @param  list<string>  $args
     */
    public function runOrFail(array $args, ?int $timeout = null): ProcessResult
    {
        $result = $this->run($args, $timeout);

        if (! $result->successful()) {
            throw RcloneException::fromOutput($result->errorOutput()."\n".$result->output(), $result->exitCode());
        }

        return $result;
    }

    /**
     * Inicia um processo Rclone em segundo plano (usado no fluxo OAuth).
     *
     * @param  list<string>  $args
     */
    public function start(array $args, ?callable $output = null, ?int $timeout = null): InvokedProcess
    {
        $pending = Process::env($this->environment());
        $pending = $timeout ? $pending->timeout($timeout) : $pending->forever();

        return $pending->start([...$this->baseCommand(), ...$args], $output);
    }

    public function about(string $remote): Quota
    {
        $result = $this->runOrFail(['about', $this->remote($remote).':', '--json']);
        $data = json_decode($result->output(), true);

        if (! is_array($data)) {
            throw new RcloneException('Resposta inesperada do Rclone ao consultar a cota.', 'invalid_response');
        }

        return Quota::fromAboutJson($data);
    }

    /**
     * Envia um arquivo local para um caminho exato no remote.
     */
    public function copyTo(string $localPath, string $remote, string $remotePath): void
    {
        if (! is_file($localPath)) {
            throw new InvalidArgumentException('Arquivo de staging inexistente.');
        }

        $this->runOrFail([
            'copyto', $localPath, $this->target($remote, $remotePath),
            '--retries', '3',
            '--low-level-retries', '10',
            '--drive-chunk-size', '32M',
        ], (int) config('drivecentral.rclone.timeouts.transfer'));
    }

    /**
     * Metadados de um arquivo (Size, ID, ...). Com $metadata, inclui também
     * os metadados do Google (ex.: "owner", o e-mail do dono).
     *
     * @return array<string, mixed>|null
     */
    public function stat(string $remote, string $remotePath, bool $metadata = false): ?array
    {
        $args = ['lsjson', '--stat', '--files-only'];

        if ($metadata) {
            $args[] = '--metadata';
        }

        $result = $this->run([...$args, $this->target($remote, $remotePath)]);

        if (! $result->successful()) {
            $error = RcloneException::fromOutput($result->errorOutput(), $result->exitCode());

            if ($error->reason === 'not_found' || $result->exitCode() === 3) {
                return null;
            }

            throw $error;
        }

        $data = json_decode($result->output(), true);

        return is_array($data) ? $data : null;
    }

    /**
     * Exclui definitivamente (sem passar pela lixeira do Google, para liberar
     * a cota). A lixeira do próprio Drive Central é a rede de segurança.
     * Arquivo inexistente é tratado como já excluído.
     */
    public function deleteFile(string $remote, string $remotePath): void
    {
        $result = $this->run(['deletefile', '--drive-use-trash=false', $this->target($remote, $remotePath)]);

        if ($result->successful()) {
            return;
        }

        $error = RcloneException::fromOutput($result->errorOutput(), $result->exitCode());

        if ($error->reason !== 'not_found' && $result->exitCode() !== 3 && $result->exitCode() !== 4) {
            throw $error;
        }
    }

    /**
     * Move/renomeia no próprio Google (sem baixar nem reenviar). O destino
     * precisa estar livre: o chamador confere antes (moveto sobrescreveria).
     */
    public function moveTo(string $remote, string $from, string $to): void
    {
        $this->runOrFail(['moveto', $this->target($remote, $from), $this->target($remote, $to)]);
    }

    /**
     * Remove pastas vazias dentro da pasta do Drive Central (ex.: depois de
     * mover arquivos). Pastas com conteúdo nunca são tocadas; falhas são
     * ignoradas (ex.: pasta criada pelo usuário que o app não pode apagar).
     */
    public function removeEmptyDirs(string $remote, string $remotePath): void
    {
        $this->run(['rmdirs', '--leave-root', $this->target($remote, $remotePath)], 300);
    }

    /**
     * Cria um arquivo vazio (marcador de identidade da conta).
     */
    public function touch(string $remote, string $remotePath): void
    {
        $this->runOrFail(['touch', $this->target($remote, $remotePath)]);
    }

    /**
     * @return list<string>
     */
    public function listNames(string $remote, string $remotePath): array
    {
        $result = $this->run(['lsf', '--files-only', $this->target($remote, $remotePath)]);

        if (! $result->successful()) {
            $error = RcloneException::fromOutput($result->errorOutput(), $result->exitCode());

            if ($error->reason === 'not_found' || $result->exitCode() === 3) {
                return [];
            }

            throw $error;
        }

        return array_values(array_filter(array_map('trim', explode("\n", $result->output()))));
    }

    /**
     * Lista recursivamente TODA a conta (metadados apenas), exceto a pasta do
     * Drive Central, entregando cada item a $onEntry conforme o Rclone produz
     * a saída (memória constante mesmo com centenas de milhares de itens).
     *
     * @param  callable(array<string, mixed>): void  $onEntry
     */
    public function listEverything(string $remote, callable $onEntry): void
    {
        $process = Process::timeout((int) config('drivecentral.rclone.timeouts.index'))
            ->env($this->environment())
            ->start([
                ...$this->baseCommand(),
                'lsjson', '-R', '--fast-list', '--no-mimetype',
                '--drive-skip-dangling-shortcuts',
                '--exclude', '/'.RemotePaths::root().'/**',
                $this->remote($remote).':',
            ]);

        $buffer = '';

        $emit = function (string $line) use ($onEntry) {
            $line = rtrim(trim($line), ',');

            if ($line === '' || $line[0] !== '{') {
                return; // "[" e "]" que abrem/fecham o array
            }

            $item = json_decode($line, true);

            if (is_array($item)) {
                $onEntry($item);
            }
        };

        $result = $process->wait(function (string $type, string $output) use (&$buffer, $emit) {
            if ($type !== 'out') {
                return;
            }

            $buffer .= $output;

            while (($pos = strpos($buffer, "\n")) !== false) {
                $emit(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
            }
        });

        $emit($buffer); // última linha (sem quebra no final)

        if (! $result->successful()) {
            throw RcloneException::fromOutput($result->errorOutput(), $result->exitCode());
        }
    }

    /**
     * Transmite o conteúdo do arquivo remoto para $onChunk.
     *
     * @param  callable(string): void  $onChunk
     */
    public function stream(string $remote, string $remotePath, callable $onChunk, ?int $offset = null, ?int $count = null): ProcessResult
    {
        $range = [];

        if ($offset !== null) {
            $range = ['--offset', (string) max(0, $offset)];
        }

        if ($count !== null) {
            $range = [...$range, '--count', (string) max(0, $count)];
        }

        $process = Process::timeout((int) config('drivecentral.rclone.timeouts.transfer'))
            ->env($this->environment())
            ->start([...$this->baseCommand(), 'cat', ...$range, $this->target($remote, $remotePath)]);

        return $process->wait(function (string $type, string $buffer) use ($onChunk) {
            if ($type === 'out') {
                $onChunk($buffer);
            }
        });
    }

    /**
     * @return list<string>
     */
    public function listRemotes(): array
    {
        $result = $this->runOrFail(['listremotes']);

        return array_values(array_filter(array_map(
            fn (string $line) => rtrim(trim($line), ':'),
            explode("\n", $result->output()),
        )));
    }

    public function deleteRemote(string $remote): void
    {
        $this->run(['config', 'delete', $this->remote($remote)]);
    }

    /**
     * E-mail da conta, quando o backend oferece `config userinfo`.
     */
    public function userEmail(string $remote): ?string
    {
        $result = $this->run(['config', 'userinfo', $this->remote($remote).':', '--json']);

        if (! $result->successful()) {
            return null;
        }

        $data = json_decode($result->output(), true);
        $email = is_array($data) ? ($data['Email'] ?? $data['email'] ?? null) : null;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public function version(): ?string
    {
        $result = Process::timeout(15)->run([(string) config('drivecentral.rclone.binary'), 'version']);

        if (! $result->successful()) {
            return null;
        }

        return preg_match('/rclone\s+(v[\d.]+\S*)/', $result->output(), $m) ? $m[1] : null;
    }

    public function remote(string $name): string
    {
        if (preg_match(self::REMOTE_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException('Nome de remote inválido.');
        }

        return $name;
    }

    /**
     * Caminho remoto sempre dentro da pasta do Drive Central, com segmentos
     * validados (sem vazio, ".", "..", barra invertida ou caracteres de
     * controle). Como o argumento sempre começa com "gdriveNN:", ele nunca é
     * interpretado como opção do Rclone.
     */
    public function target(string $remote, string $remotePath): string
    {
        if (! self::isValidPath($remotePath)) {
            throw new InvalidArgumentException('Caminho remoto inválido.');
        }

        return $this->remote($remote).':'.$remotePath;
    }

    public static function isValidPath(string $path): bool
    {
        if ($path === '' || strlen($path) > self::MAX_PATH_BYTES || ! mb_check_encoding($path, 'UTF-8')) {
            return false;
        }

        $segments = explode('/', $path);

        if ($segments[0] !== RemotePaths::root() || count($segments) > self::MAX_DEPTH) {
            return false;
        }

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..'
                || strlen($segment) > self::MAX_SEGMENT_BYTES
                || str_contains($segment, '\\')
                || preg_match('/[\x00-\x1F\x7F]/', $segment) === 1
                || trim($segment) !== $segment) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string|false>
     */
    private function environment(): array
    {
        return [
            // Nunca herdar senha/config de outro lugar.
            'RCLONE_CONFIG_PASS' => false,
            'RCLONE_PASSWORD_COMMAND' => false,
            'RCLONE_CONFIG' => false,
        ];
    }
}
