<?php

namespace App\Jobs;

use App\Enums\FileStatus;
use App\Models\StoredFile;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\QuotaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Exclusão definitiva: remove do Google Drive e só então apaga o registro.
 */
class DeleteRemoteFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [15, 60];

    public function __construct(public int $fileId) {}

    public function handle(RcloneRunner $rclone, QuotaService $quotas): void
    {
        $file = StoredFile::query()->with('account')->find($this->fileId);

        if (! $file || $file->status !== FileStatus::Deleting) {
            return;
        }

        if ($file->account && $file->remote_path) {
            $rclone->deleteFile($file->account->remote_name, $file->remote_path);
            $quotas->adjust($file->account, -$file->size);
        }

        @unlink($file->stagingPath());
        $file->delete();
    }

    public function failed(?Throwable $exception): void
    {
        StoredFile::query()->whereKey($this->fileId)->update([
            'error' => $exception instanceof RcloneException
                ? $exception->forStorage()
                : 'Não foi possível excluir do Google Drive. Tente novamente.',
        ]);
    }
}
