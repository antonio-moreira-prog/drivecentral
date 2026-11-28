<?php

namespace App\Jobs;

use App\Enums\FileStatus;
use App\Models\StoredFile;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\RemotePathPlanner;
use App\Services\Storage\RemotePaths;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Mantém o arquivo no Google Drive com o mesmo nome e a mesma pasta do Drive
 * Central (renomear, mover, lixeira, restaurar e migração dos caminhos UUID
 * antigos). Movimento feito no próprio Google: nada é baixado ou reenviado.
 */
class SyncRemotePath implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public int $uniqueFor = 600;

    public function __construct(public int $fileId) {}

    public function uniqueId(): string
    {
        return (string) $this->fileId;
    }

    public function handle(RcloneRunner $rclone, RemotePathPlanner $planner): void
    {
        $file = StoredFile::query()->with(['account', 'folder'])->find($this->fileId);

        if (! $file || $file->status !== FileStatus::Available || ! $file->account || ! $file->remote_path) {
            return;
        }

        $remote = $file->account->remote_name;
        $target = $planner->resolve($file, $remote);

        if ($target !== $file->remote_path) {
            $current = $rclone->stat($remote, $file->remote_path);

            if ($current === null) {
                // Movimento anterior concluído no Google mas não registrado?
                $atTarget = $rclone->stat($remote, $target);

                if ($atTarget === null || (int) ($atTarget['Size'] ?? -1) !== $file->size) {
                    $file->forceFill(['error' => 'O arquivo não foi encontrado no Google Drive no local esperado.'])->save();

                    return;
                }
            } else {
                $rclone->moveTo($remote, $file->remote_path, $target);
            }

            $file->forceFill(['remote_path' => $target, 'error' => null])->save();
        }

        if ($file->drive_file_id === null) {
            $stat = $rclone->stat($remote, $target);
            $id = $stat['ID'] ?? null;

            if (is_string($id) && $id !== '') {
                $file->forceFill(['drive_file_id' => $id])->save();
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        StoredFile::query()->whereKey($this->fileId)->update([
            'error' => $exception instanceof RcloneException
                ? $exception->forStorage()
                : 'Não foi possível organizar o arquivo no Google Drive. Uma nova tentativa será feita automaticamente.',
        ]);
    }

    /**
     * Enfileira a sincronização de todos os arquivos cujo caminho no Google
     * difere do desejado (ou sem ID do Google). Idempotente.
     */
    public static function queueOutOfSync(): int
    {
        $count = 0;

        StoredFile::query()
            ->with('folder')
            ->where('status', FileStatus::Available)
            ->whereNotNull('google_account_id')
            ->whereNotNull('remote_path')
            ->chunkById(200, function ($files) use (&$count) {
                foreach ($files as $file) {
                    $desired = RemotePaths::forFile($file);
                    $isVariant = $file->remote_path !== null && self::isVariantOf($file->remote_path, $desired);

                    if (($file->remote_path !== $desired && ! $isVariant) || $file->drive_file_id === null) {
                        self::dispatch($file->id);
                        $count++;
                    }
                }
            });

        return $count;
    }

    private static function isVariantOf(string $path, string $desired): bool
    {
        for ($n = 2; $n <= 50; $n++) {
            if ($path === RemotePaths::variant($desired, $n)) {
                return true;
            }
        }

        return false;
    }
}
