<?php

namespace App\Jobs;

use App\Models\GoogleAccount;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\RemotePaths;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Remove pastas que ficaram vazias dentro de "DriveCentral" depois de
 * renomear/mover arquivos (ex.: a antiga DriveCentral/files/...). Pastas com
 * qualquer conteúdo nunca são tocadas.
 */
class CleanupRemoteDirs implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(RcloneRunner $rclone): void
    {
        if ($account = GoogleAccount::query()->find($this->accountId)) {
            $rclone->removeEmptyDirs($account->remote_name, RemotePaths::root());
        }
    }
}
