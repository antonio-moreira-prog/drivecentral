<?php

namespace App\Http\Controllers;

use App\Enums\FileStatus;
use App\Http\Controllers\Drive\AccountController;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Services\Storage\QuotaService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(QuotaService $quotas): Response
    {
        $accounts = GoogleAccount::query()->orderBy('id')->get();

        return Inertia::render('Dashboard', [
            'summary' => [
                ...$quotas->summary(),
                'files' => StoredFile::query()->notTrashed()->where('status', FileStatus::Available)->count(),
                'pending' => StoredFile::query()->whereIn('status', FileStatus::reserving())->count(),
                'failed' => StoredFile::query()->where('status', FileStatus::Failed)->count(),
            ],
            'accounts' => $accounts->map(fn (GoogleAccount $a) => AccountController::present($a))->all(),
            'recent' => StoredFile::query()
                ->with('account')
                ->notTrashed()
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (StoredFile $f) => $f->toPublicArray())
                ->all(),
        ]);
    }
}
