<?php

namespace App\Services\Storage;

/**
 * Caminhos remotos são gerados pelo servidor a partir de UUIDs. O nome dado
 * pelo usuário NUNCA é usado como caminho no Google Drive.
 */
final class RemotePaths
{
    public static function root(): string
    {
        return (string) config('drivecentral.rclone.remote_root');
    }

    public static function forFile(string $uuid): string
    {
        $uuid = strtolower($uuid);

        return self::root().'/files/'.substr($uuid, 0, 2).'/'.$uuid;
    }

    public static function markersDir(): string
    {
        return self::root().'/accounts';
    }

    public static function marker(string $accountUuid): string
    {
        return self::markersDir().'/'.strtolower($accountUuid);
    }
}
