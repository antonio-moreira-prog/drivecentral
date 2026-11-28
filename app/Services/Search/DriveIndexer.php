<?php

namespace App\Services\Search;

use App\Models\DriveEntry;
use App\Models\GoogleAccount;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Monta o índice de busca de uma conta Google: lista (somente metadados) tudo
 * que existe na conta fora da pasta DriveCentral.
 *
 * O índice novo é gravado com uma "geração" nova; a busca só enxerga a geração
 * atual da conta. Assim, enquanto a varredura roda (ou se ela falhar), o
 * índice anterior continua valendo por inteiro.
 */
class DriveIndexer
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    private const BATCH = 500;

    /** @var list<array<string, mixed>> */
    private array $pending = [];

    public function __construct(private readonly RcloneRunner $rclone) {}

    public function index(GoogleAccount $account): bool
    {
        if (! $account->canIndex()) {
            return false;
        }

        $current = $account->index_generation;
        $next = $current + 1;

        // Sobras de uma varredura interrompida (container reiniciado etc.).
        DriveEntry::query()->where('google_account_id', $account->id)->where('generation', '>', $current)->delete();

        $account->forceFill([
            'index_status' => self::STATUS_RUNNING,
            'index_started_at' => now(),
            'index_error' => null,
        ])->save();

        $this->pending = [];
        $count = 0;

        try {
            $this->rclone->listEverything($account->remote_name, function (array $item) use ($account, $next, &$count) {
                $row = $this->toRow($item, $account->id, $next);

                if ($row === null) {
                    return;
                }

                $this->pending[] = $row;
                $count++;

                if (count($this->pending) >= self::BATCH) {
                    $this->flush();
                }
            });

            $this->flush();

            DB::transaction(function () use ($account, $next, $count) {
                $account->forceFill([
                    'index_generation' => $next,
                    'index_status' => self::STATUS_DONE,
                    'indexed_count' => $count,
                    'indexed_at' => now(),
                    'index_error' => null,
                ])->save();

                DriveEntry::query()->where('google_account_id', $account->id)->where('generation', '<', $next)->delete();
            });

            return true;
        } catch (Throwable $e) {
            $this->pending = [];
            DriveEntry::query()->where('google_account_id', $account->id)->where('generation', $next)->delete();

            $this->markFailed($account, $e instanceof RcloneException
                ? $e->forStorage()
                : 'Erro inesperado ao indexar os arquivos desta conta.');

            Log::warning('Falha ao indexar conta', [
                'remote' => $account->remote_name,
                'error' => $e instanceof RcloneException ? $e->reason : get_class($e),
            ]);

            return false;
        }
    }

    private function flush(): void
    {
        if ($this->pending !== []) {
            DriveEntry::query()->insert($this->pending);
            $this->pending = [];
        }
    }

    public function markFailed(GoogleAccount $account, string $message): void
    {
        $account->forceFill([
            'index_status' => self::STATUS_FAILED,
            'index_error' => mb_strimwidth($message, 0, 490, '…'),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function toRow(array $item, int $accountId, int $generation): ?array
    {
        $path = $item['Path'] ?? null;
        $name = $item['Name'] ?? null;

        if (! is_string($path) || $path === '' || ! is_string($name) || $name === '') {
            return null;
        }

        $id = $item['ID'] ?? null;
        $size = $item['Size'] ?? null;

        return [
            'google_account_id' => $accountId,
            'generation' => $generation,
            'drive_id' => is_string($id) && preg_match(DriveEntry::ID_PATTERN, $id) === 1 ? $id : null,
            'name' => mb_substr($name, 0, 512),
            'search_name' => mb_substr(DriveEntry::normalize($name), 0, 512),
            'path' => $path,
            'is_dir' => (bool) ($item['IsDir'] ?? false),
            // Documentos nativos do Google (Docs, Planilhas) vêm com -1.
            'size' => is_int($size) && $size >= 0 ? $size : null,
            'modified_at' => $this->parseTime($item['ModTime'] ?? null),
        ];
    }

    private function parseTime(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }
}
