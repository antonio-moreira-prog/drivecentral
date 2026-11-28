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
 *
 * O marcador é um arquivo vazio em DriveCentral/.drivecentral/contas/<uuid>.
 * Versões até 0.2.x usavam DriveCentral/accounts/<uuid>; ele é migrado.
 */
class AccountIdentity
{
    public function __construct(private readonly RcloneRunner $rclone) {}

    public function verify(GoogleAccount $account): bool
    {
        $uuid = strtolower($account->uuid);
        $remote = $account->remote_name;

        if (in_array($uuid, $this->names($remote, RemotePaths::markersDir()), true)) {
            $this->fillEmail($account);

            return true;
        }

        if (in_array($uuid, $this->names($remote, RemotePaths::legacyMarkersDir()), true)) {
            $this->rclone->touch($remote, RemotePaths::marker($account->uuid));
            $this->rclone->deleteFile($remote, RemotePaths::legacyMarker($account->uuid));
            $this->rclone->removeEmptyDirs($remote, RemotePaths::root());
            $this->fillEmail($account);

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
            $stat = $this->rclone->stat($remote, (string) $sample->remote_path);

            if ($stat === null || (int) ($stat['Size'] ?? -1) !== $sample->size) {
                return false;
            }
        } elseif ($account->files()->exists()) {
            // Só há envios em andamento/falhos: não dá para provar a identidade.
            return false;
        }

        $this->rclone->touch($remote, RemotePaths::marker($account->uuid));
        $this->fillEmail($account);

        return true;
    }

    /**
     * Todos os marcadores visíveis neste remote (novos e antigos).
     *
     * @return list<string>
     */
    public function allMarkers(string $remote): array
    {
        return array_values(array_unique([
            ...$this->names($remote, RemotePaths::markersDir()),
            ...$this->names($remote, RemotePaths::legacyMarkersDir()),
        ]));
    }

    /**
     * O Rclone não informa o e-mail da conta Google; o dono ("owner") do
     * marcador é a própria conta. Usado para abrir links na conta certa.
     */
    public function fillEmail(GoogleAccount $account): void
    {
        if ($account->email !== null) {
            return;
        }

        $stat = $this->rclone->stat($account->remote_name, RemotePaths::marker($account->uuid), metadata: true);
        $owner = $stat['Metadata']['owner'] ?? null;

        if (is_string($owner) && filter_var($owner, FILTER_VALIDATE_EMAIL)) {
            $account->forceFill(['email' => strtolower($owner)])->save();
        }
    }

    /**
     * @return list<string>
     */
    private function names(string $remote, string $dir): array
    {
        return array_map('strtolower', $this->rclone->listNames($remote, $dir));
    }
}
