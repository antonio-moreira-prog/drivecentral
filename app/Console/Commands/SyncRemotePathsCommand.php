<?php

namespace App\Console\Commands;

use App\Jobs\CleanupRemoteDirs;
use App\Jobs\SyncRemotePath;
use App\Models\GoogleAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Coloca no Google Drive os nomes e pastas reais do Drive Central (inclusive
 * migrando arquivos enviados por versões antigas, com nome UUID).
 */
#[Signature('drivecentral:sync-remote-paths')]
#[Description('Organiza os arquivos no Google Drive com os nomes e pastas do Drive Central')]
class SyncRemotePathsCommand extends Command
{
    public function handle(): int
    {
        $queued = SyncRemotePath::queueOutOfSync();

        if ($queued > 0) {
            GoogleAccount::query()->pluck('id')->each(
                fn (int $id) => CleanupRemoteDirs::dispatch($id)->delay(now()->addMinutes(10)),
            );
        }

        $this->info("{$queued} arquivo(s) enviados para organização no Google Drive.");

        return self::SUCCESS;
    }
}
