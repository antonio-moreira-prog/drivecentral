<?php

namespace App\Services\Accounts;

use App\Enums\FileStatus;
use App\Models\GoogleAccount;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\RemotePaths;

/**
 * Confirma que o token gravado em um remote pertence à MESMA conta Google
 * conectada originalmente (proteção contra reconectar/autorizar outra conta,
 * o que faria arquivos "sumirem" e espaço ser contado errado).
 */
class AccountIdentity
{
    public function __construct(private readonly RcloneRunner $rclone) {}

    public function verify(GoogleAccount $account): bool
    {
        $markers = array_map('strtolower', $this->rclone->listNames($account->remote_name, RemotePaths::markersDir()));

        if (in_array(strtolower($account->uuid), $markers, true)) {
            return true;
        }

        // Marcador ausente (ex.: pasta apagada no Google Drive): confere um
        // arquivo conhecido desta conta antes de recriar o marcador.
        $sample = $account->files()
            ->where('status', FileStatus::Available)
            ->whereNotNull('remote_path')
            ->latest('id')
            ->first();

        if ($sample !== null) {
            $stat = $this->rclone->stat($account->remote_name, (string) $sample->remote_path);

            if ($stat === null || (int) ($stat['Size'] ?? -1) !== $sample->size) {
                return false;
            }
        } elseif ($account->files()->exists()) {
            // Só há envios em andamento/falhos: não dá para provar a identidade.
            return false;
        }

        $this->rclone->touch($account->remote_name, RemotePaths::marker($account->uuid));

        return true;
    }
}
