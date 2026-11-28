<?php

namespace App\Support;

/**
 * Formatação de tamanhos sem depender da extensão intl.
 */
final class Bytes
{
    public static function human(int|float $bytes, int $precision = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $bytes = max(0, (float) $bytes);
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return str_replace('.', ',', (string) round($bytes, $i === 0 ? 0 : $precision)).' '.$units[$i];
    }
}
