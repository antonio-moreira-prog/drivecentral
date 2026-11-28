<?php

namespace App\Services\Rclone;

/**
 * Remove segredos de qualquer texto vindo do Rclone antes de gravá-lo em log,
 * banco ou relatório de diagnóstico.
 */
final class Redactor
{
    /** @var array<string, string> */
    private const PATTERNS = [
        // JSON de token OAuth inteiro: {"access_token": ... }
        '/\{[^{}]*"(?:access_token|refresh_token)"[^{}]*\}/i' => '{[TOKEN REMOVIDO]}',
        '/"(access_token|refresh_token|id_token|client_secret)"\s*:\s*"[^"]*"/i' => '"$1":"[REMOVIDO]"',
        '/\b(token|client_secret|client_id|password|pass)\s*[=:]\s*\S+/i' => '$1=[REMOVIDO]',
        // Access tokens do Google (ya29.*) e refresh tokens (1//*).
        '/ya29\.[0-9A-Za-z\-_\.]+/' => '[TOKEN REMOVIDO]',
        '/\b1\/\/[0-9A-Za-z\-_]+/' => '[TOKEN REMOVIDO]',
        // Client secrets do Google Cloud.
        '/GOCSPX-[0-9A-Za-z\-_]+/' => '[REMOVIDO]',
        // Códigos de autorização em URLs de callback.
        '/([?&](?:code|state)=)[^&\s"]+/i' => '$1[REMOVIDO]',
    ];

    public static function clean(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }

    /**
     * Última linha relevante, limpa e curta, para exibição ao usuário.
     */
    public static function summary(string $text, int $max = 300): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', self::clean($text)) ?: [])));
        $last = $lines === [] ? '' : $lines[count($lines) - 1];

        return mb_strimwidth($last, 0, $max, '…');
    }
}
