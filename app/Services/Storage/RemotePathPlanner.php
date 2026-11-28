<?php

namespace App\Services\Storage;

use App\Models\StoredFile;
use App\Services\Rclone\RcloneRunner;
use RuntimeException;

/**
 * Decide o caminho final de um arquivo no Google sem nunca sobrescrever
 * outro arquivo que já esteja lá com o mesmo nome (o Rclone sobrescreveria
 * em copyto/moveto). Em caso de conflito usa "nome (2).ext", "nome (3).ext"...
 */
class RemotePathPlanner
{
    private const MAX_VARIANTS = 50;

    public function __construct(private readonly RcloneRunner $rclone) {}

    /**
     * Primeiro caminho livre (desejado ou variação), ignorando onde o arquivo
     * está hoje. Usado no envio.
     */
    public function resolveFree(StoredFile $file, string $remote): string
    {
        $desired = RemotePaths::forFile($file);

        for ($n = 1; $n <= self::MAX_VARIANTS; $n++) {
            $candidate = $n === 1 ? $desired : RemotePaths::variant($desired, $n);

            if ($this->rclone->stat($remote, $candidate) === null) {
                return $candidate;
            }
        }

        throw new RuntimeException('Não foi encontrado um nome livre para o arquivo no Google Drive.');
    }

    /**
     * Caminho livre para $file na conta dele. Se o arquivo já está num
     * caminho equivalente (o desejado ou uma variação "(n)"), mantém.
     */
    public function resolve(StoredFile $file, string $remote): string
    {
        $desired = RemotePaths::forFile($file);

        if ($file->remote_path === $desired) {
            return $desired;
        }

        for ($n = 1; $n <= self::MAX_VARIANTS; $n++) {
            $candidate = $n === 1 ? $desired : RemotePaths::variant($desired, $n);

            // Já está numa variação válida do nome desejado: não move à toa.
            if ($candidate === $file->remote_path) {
                return $candidate;
            }

            $existing = $this->rclone->stat($remote, $candidate);

            if ($existing === null) {
                return $candidate;
            }

            // O próprio arquivo já está ali (ex.: movimento interrompido).
            if ($file->drive_file_id !== null && ($existing['ID'] ?? null) === $file->drive_file_id) {
                return $candidate;
            }
        }

        throw new RuntimeException('Não foi encontrado um nome livre para o arquivo no Google Drive.');
    }
}
