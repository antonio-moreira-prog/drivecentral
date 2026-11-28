<?php

namespace App\Services\Storage;

use App\Enums\AccountStatus;
use App\Enums\FileStatus;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Support\Bytes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Escolhe a conta Google que vai receber cada arquivo.
 *
 * Estratégia: conta conectada com MAIS espaço efetivamente disponível, onde
 * disponível = livre informado pelo Google − reservas de uploads em andamento
 * − margem de segurança. As contas são travadas (SELECT ... FOR UPDATE) durante
 * a escolha, então dois uploads simultâneos não reservam o mesmo espaço.
 */
class PlacementService
{
    /**
     * Cria o registro do arquivo já com a conta reservada.
     *
     * @param  array{name: string, size: int, mime_type?: string|null, folder_id?: int|null}  $attributes
     *
     * @throws NoSpaceAvailableException
     */
    public function reserve(array $attributes): StoredFile
    {
        return DB::transaction(function () use ($attributes) {
            $account = $this->pickAccount((int) $attributes['size']);
            $uuid = (string) Str::uuid();

            $file = StoredFile::query()->create([
                'uuid' => $uuid,
                'name' => $attributes['name'],
                'size' => (int) $attributes['size'],
                'mime_type' => $attributes['mime_type'] ?? null,
                'folder_id' => $attributes['folder_id'] ?? null,
                'google_account_id' => $account->id,
                'status' => FileStatus::Uploading,
                'received_bytes' => 0,
            ]);

            // Destino provisório; o definitivo é decidido no envio ao Google.
            $file->forceFill(['remote_path' => RemotePaths::forFile($file)])->save();

            return $file;
        });
    }

    /**
     * Reatribui um arquivo que falhou (a conta original pode ter ficado sem
     * espaço ou sem autorização).
     *
     * @throws NoSpaceAvailableException
     */
    public function reassign(StoredFile $file): StoredFile
    {
        return DB::transaction(function () use ($file) {
            $account = $this->pickAccount($file->size);

            $file->forceFill([
                'google_account_id' => $account->id,
                'status' => FileStatus::Staged,
                'error' => null,
            ])->save();

            return $file;
        });
    }

    /**
     * @throws NoSpaceAvailableException
     */
    public function pickAccount(int $size): GoogleAccount
    {
        $margin = (int) config('drivecentral.uploads.account_free_margin');

        $accounts = GoogleAccount::query()
            ->where('status', AccountStatus::Connected)
            ->whereNotNull('quota_free')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $best = null;
        $bestAvailable = -1;

        foreach ($accounts as $account) {
            $available = $this->availableBytes($account, $margin);

            if ($available >= $size && $available > $bestAvailable) {
                $best = $account;
                $bestAvailable = $available;
            }
        }

        if ($best === null) {
            throw new NoSpaceAvailableException($this->noSpaceMessage($size, $accounts->count()));
        }

        return $best;
    }

    public function availableBytes(GoogleAccount $account, ?int $margin = null): int
    {
        $margin ??= (int) config('drivecentral.uploads.account_free_margin');

        return max(0, (int) $account->quota_free - $account->reservedBytes() - $margin);
    }

    private function noSpaceMessage(int $size, int $connected): string
    {
        if ($connected === 0) {
            return 'Nenhuma conta Google conectada e verificada. Conecte uma conta em "Contas Google".';
        }

        return 'Nenhuma conta Google tem '.Bytes::human($size).' livres para este arquivo (considerando uploads em andamento e a margem de segurança).';
    }
}
