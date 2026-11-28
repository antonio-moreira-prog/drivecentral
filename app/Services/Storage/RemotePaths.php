<?php

namespace App\Services\Storage;

use App\Models\Folder;
use App\Models\StoredFile;

/**
 * Onde cada arquivo fica no Google Drive.
 *
 * Os arquivos ficam com o MESMO nome e a MESMA estrutura de pastas do Drive
 * Central, dentro da pasta "DriveCentral" de cada conta. Assim eles continuam
 * fáceis de achar pelo próprio Google Drive, mesmo sem o aplicativo:
 *
 *   DriveCentral/Documentos/Fiscal/nota.pdf
 *
 * Os nomes vêm de DisplayName (sem "/", "\", caracteres de controle, "." ou
 * ".."), e o RcloneRunner valida cada segmento de novo antes de executar.
 *
 * Itens internos (lixeira e marcadores de identidade das contas) ficam em
 * "DriveCentral/.drivecentral", separados dos arquivos do usuário. Nomes de
 * pasta do usuário nunca começam com "." (DisplayName remove), então não há
 * colisão com essa pasta.
 */
final class RemotePaths
{
    public const SYSTEM_DIR = '.drivecentral';

    public static function root(): string
    {
        return (string) config('drivecentral.rclone.remote_root');
    }

    /**
     * Caminho desejado para o arquivo, de acordo com nome, pasta virtual e
     * se está na lixeira.
     */
    public static function forFile(StoredFile $file): string
    {
        if ($file->trashed_at !== null) {
            return self::trashDir().'/'.substr(strtolower($file->uuid), 0, 8).' '.$file->name;
        }

        $segments = [self::root()];

        if ($file->folder_id !== null) {
            $folder = $file->relationLoaded('folder') ? $file->folder : Folder::query()->find($file->folder_id);

            foreach ($folder?->ancestry() ?? [] as $node) {
                $segments[] = $node->name;
            }
        }

        $segments[] = $file->name;

        return implode('/', $segments);
    }

    /**
     * Variação para quando já existe outro arquivo com o mesmo nome no
     * Google: "nota.pdf" -> "nota (2).pdf".
     */
    public static function variant(string $path, int $n): string
    {
        $dir = dirname($path);
        $name = basename($path);
        $dot = strrpos($name, '.');

        $base = $dot !== false && $dot > 0 ? substr($name, 0, $dot) : $name;
        $ext = $dot !== false && $dot > 0 ? substr($name, $dot) : '';

        return $dir.'/'.$base.' ('.$n.')'.$ext;
    }

    /**
     * Caminho usado pelas versões até 0.2.x (UUID, sem nome legível).
     */
    public static function legacyForUuid(string $uuid): string
    {
        $uuid = strtolower($uuid);

        return self::root().'/files/'.substr($uuid, 0, 2).'/'.$uuid;
    }

    public static function systemDir(): string
    {
        return self::root().'/'.self::SYSTEM_DIR;
    }

    public static function trashDir(): string
    {
        return self::systemDir().'/lixeira';
    }

    public static function markersDir(): string
    {
        return self::systemDir().'/contas';
    }

    public static function marker(string $accountUuid): string
    {
        return self::markersDir().'/'.strtolower($accountUuid);
    }

    /**
     * Pasta de marcadores usada até a versão 0.2.x.
     */
    public static function legacyMarkersDir(): string
    {
        return self::root().'/accounts';
    }

    public static function legacyMarker(string $accountUuid): string
    {
        return self::legacyMarkersDir().'/'.strtolower($accountUuid);
    }
}
