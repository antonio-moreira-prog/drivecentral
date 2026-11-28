<?php

use App\Enums\FileStatus;
use App\Jobs\RefreshAccountQuota;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Services\Accounts\AccountConnector;
use Illuminate\Support\Facades\Schedule;

// Atualiza a cota real de todas as contas periodicamente.
Schedule::call(function () {
    GoogleAccount::query()->pluck('id')->each(fn (int $id) => RefreshAccountQuota::dispatch($id));
})->everyThirtyMinutes()->name('drivecentral:refresh-quotas')->withoutOverlapping();

// Uploads abandonados no navegador liberam a reserva e o staging.
Schedule::call(function () {
    $hours = (int) config('drivecentral.uploads.abandon_after_hours');

    StoredFile::query()
        ->where('status', FileStatus::Uploading)
        ->where('updated_at', '<', now()->subHours($hours))
        ->each(function (StoredFile $file) {
            @unlink($file->stagingPath());
            $file->delete();
        });
})->hourly()->name('drivecentral:cleanup-uploads')->withoutOverlapping();

Schedule::call(fn () => app(AccountConnector::class)->expireStaleSessions())
    ->everyFiveMinutes()
    ->name('drivecentral:expire-oauth');

// Backup local diário (banco + configuração), mantendo os 14 mais recentes.
Schedule::command('drivecentral:backup --keep=14')->dailyAt('12:30')->name('drivecentral:backup')->withoutOverlapping();
