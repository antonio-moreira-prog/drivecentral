<?php

namespace App\Services\Storage;

use App\Enums\AccountStatus;
use App\Models\GoogleAccount;
use App\Services\Accounts\AccountIdentity;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use Illuminate\Support\Facades\Log;

class QuotaService
{
    public function __construct(
        private readonly RcloneRunner $rclone,
        private readonly AccountIdentity $identity,
    ) {}

    /**
     * Consulta a cota real no Google. Em falha, marca a conta com erro
     * (ela deixa de receber novos uploads até voltar a responder).
     */
    public function refresh(GoogleAccount $account): bool
    {
        try {
            $quota = $this->rclone->about($account->remote_name);

            // Garante que o token ainda pertence à MESMA conta Google.
            if (! $this->identity->verify($account)) {
                throw new RcloneException(
                    'A autorização atual não corresponde a esta conta Google (ou o Client OAuth mudou). Use "Reconectar" e escolha a conta correta.',
                    'identity_mismatch',
                );
            }

            $account->applyQuota($quota);

            return true;
        } catch (RcloneException $e) {
            $account->forceFill([
                'status' => AccountStatus::Error,
                'last_error' => $e->forStorage(),
            ])->save();

            Log::warning('Falha ao consultar cota', [
                'remote' => $account->remote_name,
                'reason' => $e->reason,
            ]);

            return false;
        }
    }

    /**
     * Ajuste local imediato após um upload/exclusão (a próxima consulta ao
     * Google corrige qualquer diferença).
     */
    public function adjust(GoogleAccount $account, int $deltaUsed): void
    {
        if ($account->quota_free === null) {
            return;
        }

        $account->forceFill([
            'quota_used' => max(0, (int) $account->quota_used + $deltaUsed),
            'quota_free' => max(0, (int) $account->quota_free - $deltaUsed),
        ])->save();
    }

    /**
     * @return array{total: int, used: int, free: int, stored: int, accounts: int, connected: int}
     */
    public function summary(): array
    {
        $accounts = GoogleAccount::query()->get();

        $summary = ['total' => 0, 'used' => 0, 'free' => 0, 'stored' => 0, 'accounts' => $accounts->count(), 'connected' => 0];

        foreach ($accounts as $account) {
            $summary['total'] += (int) $account->quota_total;
            $summary['used'] += (int) $account->quota_used;
            $summary['free'] += (int) $account->quota_free;
            $summary['stored'] += $account->storedBytes();

            if ($account->status === AccountStatus::Connected) {
                $summary['connected']++;
            }
        }

        return $summary;
    }
}
