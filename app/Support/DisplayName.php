<?php

namespace App\Support;

use App\Models\Folder;
use App\Models\StoredFile;
use Closure;

/**
 * Nomes exibidos para arquivos e pastas virtuais. Eles existem só no banco
 * (o caminho remoto é sempre um UUID), mas ainda assim são higienizados para
 * evitar caracteres de controle, separadores de caminho e nomes ambíguos.
 */
final class DisplayName
{
    public const MAX = 200;

    public static function normalize(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = str_replace(['/', '\\'], '-', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return trim($name, " \t.");
    }

    /**
     * Regra de validação para usar em $request->validate().
     */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
                $fail('Nome inválido.');

                return;
            }

            $normalized = self::normalize($value);

            if ($normalized === '' || $normalized === '.' || $normalized === '..') {
                $fail('Informe um nome válido.');
            } elseif (mb_strlen($normalized) > self::MAX) {
                $fail('O nome pode ter no máximo '.self::MAX.' caracteres.');
            }
        };
    }

    /**
     * Garante nome único dentro da pasta: "foto.jpg" -> "foto (2).jpg".
     */
    public static function uniqueFileName(?int $folderId, string $name, ?int $ignoreId = null): string
    {
        $exists = fn (string $candidate) => StoredFile::query()
            ->where('folder_id', $folderId)
            ->whereNull('trashed_at')
            ->where('name', $candidate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        return self::uniquify($name, $exists);
    }

    public static function uniqueFolderName(?int $parentId, string $name, ?int $ignoreId = null): string
    {
        $exists = fn (string $candidate) => Folder::query()
            ->where('parent_id', $parentId)
            ->where('name', $candidate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        return self::uniquify($name, $exists, keepExtension: false);
    }

    /**
     * @param  Closure(string): bool  $exists
     */
    private static function uniquify(string $name, Closure $exists, bool $keepExtension = true): string
    {
        if (! $exists($name)) {
            return $name;
        }

        $dot = $keepExtension ? mb_strrpos($name, '.') : false;
        $base = $dot !== false && $dot > 0 ? mb_substr($name, 0, $dot) : $name;
        $ext = $dot !== false && $dot > 0 ? mb_substr($name, $dot) : '';

        for ($i = 2; $i < 1000; $i++) {
            $candidate = mb_strimwidth($base, 0, self::MAX - mb_strlen($ext) - 6)." ({$i}){$ext}";

            if (! $exists($candidate)) {
                return $candidate;
            }
        }

        return mb_strimwidth($base, 0, 150).' '.bin2hex(random_bytes(4)).$ext;
    }
}
