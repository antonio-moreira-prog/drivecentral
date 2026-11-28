<?php

namespace App\Jobs;

use App\Enums\FileStatus;
use App\Models\StoredFile;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\QuotaService;
use App\Services\Storage\RemotePathPlanner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envia o arquivo do staging local para a conta Google escolhida.
 */
class TransferFileToDrive implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $fileId)
    {
        $this->timeout = (int) config('drivecentral.rclone.timeouts.transfer') + 300;
    }

    public function uniqueId(): string
    {
        return (string) $this->fileId;
    }

    public function handle(RcloneRunner $rclone, QuotaService $quotas, RemotePathPlanner $planner): void
    {
        $file = StoredFile::query()->with(['account', 'folder'])->find($this->fileId);

        if (! $file || ! in_array($file->status, [FileStatus::Staged, FileStatus::Transferring], true)) {
            return;
        }

        $account = $file->account;
        $staging = $file->stagingPath();

        if (! $account || ! $file->remote_path) {
            $this->markFailed($file, 'Arquivo sem conta de destino.');

            return;
        }

        if (! is_file($staging) || filesize($staging) !== $file->size) {
            $this->markFailed($file, 'O arquivo temporário local não foi encontrado ou está incompleto. Envie novamente.');

            return;
        }

        $file->forceFill(['status' => FileStatus::Transferring, 'error' => null])->save();

        try {
            // Nome e pasta reais no Google, sem sobrescrever outro arquivo.
            // Numa nova tentativa, reaproveita o mesmo destino (envio parcial).
            $target = $this->attempts() > 1 && $file->remote_path
                ? $file->remote_path
                : $planner->resolveFree($file, $account->remote_name);

            $file->forceFill(['remote_path' => $target])->save();

            $rclone->copyTo($staging, $account->remote_name, $file->remote_path);

            // Confirma que o arquivo existe no Drive com o tamanho certo.
            $stat = $rclone->stat($account->remote_name, $file->remote_path);

            if (! $stat || (int) ($stat['Size'] ?? -1) !== $file->size) {
                throw new RcloneException('O Google Drive não confirmou o arquivo enviado.', 'verify_failed');
            }
        } catch (RcloneException $e) {
            if ($e->reason === 'no_space' || $e->reason === 'auth_revoked' || $this->attempts() >= $this->tries) {
                $this->markFailed($file, $e->forStorage());
                $quotas->refresh($account);

                return;
            }

            $file->forceFill(['status' => FileStatus::Staged, 'error' => $e->forStorage()])->save();

            throw $e;
        }

        $file->forceFill([
            'status' => FileStatus::Available,
            'uploaded_at' => now(),
            'error' => null,
            'drive_file_id' => is_string($stat['ID'] ?? null) ? $stat['ID'] : null,
        ])->save();

        @unlink($staging);

        $quotas->adjust($account, $file->size);
        RefreshAccountQuota::dispatch($account->id)->delay(now()->addSeconds(10));
    }

    private function markFailed(StoredFile $file, string $message): void
    {
        $file->forceFill(['status' => FileStatus::Failed, 'error' => $message])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $file = StoredFile::query()->find($this->fileId);

        if ($file && $file->status !== FileStatus::Available) {
            $this->markFailed($file, $exception instanceof RcloneException
                ? $exception->forStorage()
                : 'Falha ao enviar ao Google Drive. Tente novamente.');
        }

        Log::warning('Transferência falhou', ['file' => $this->fileId, 'error' => $exception ? get_class($exception) : null]);
    }
}
