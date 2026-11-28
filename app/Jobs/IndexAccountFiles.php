<?php

namespace App\Jobs;

use App\Models\GoogleAccount;
use App\Services\Search\DriveIndexer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Atualiza o índice de busca de uma conta. Roda na fila "index", que o worker
 * só atende quando não há envios pendentes na fila "default".
 */
class IndexAccountFiles implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 3600;

    public function __construct(public int $accountId)
    {
        $this->onQueue('index');
        $this->timeout = (int) config('drivecentral.rclone.timeouts.index') + 60;
    }

    /**
     * Marca a conta como "na fila" e despacha a varredura.
     */
    public static function queueFor(GoogleAccount $account): void
    {
        if (! $account->canIndex()) {
            return;
        }

        if ($account->index_status !== DriveIndexer::STATUS_RUNNING) {
            $account->forceFill(['index_status' => DriveIndexer::STATUS_QUEUED, 'index_error' => null])->save();
        }

        self::dispatch($account->id);
    }

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(DriveIndexer $indexer): void
    {
        if ($account = GoogleAccount::query()->find($this->accountId)) {
            $indexer->index($account);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($account = GoogleAccount::query()->find($this->accountId)) {
            app(DriveIndexer::class)->markFailed($account, 'A indexação foi interrompida (tempo esgotado ou reinício). Tente atualizar o índice de novo.');
        }
    }
}
