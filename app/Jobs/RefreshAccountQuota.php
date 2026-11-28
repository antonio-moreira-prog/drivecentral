<?php

namespace App\Jobs;

use App\Models\GoogleAccount;
use App\Services\Storage\QuotaService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshAccountQuota implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 60;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(QuotaService $quotas): void
    {
        if ($account = GoogleAccount::query()->find($this->accountId)) {
            $quotas->refresh($account);
        }
    }
}
