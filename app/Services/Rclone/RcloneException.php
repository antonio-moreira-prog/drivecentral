<?php

namespace App\Services\Rclone;

use RuntimeException;

/**
 * Erro do Rclone com mensagem amigável (pt-BR) e detalhe técnico já
 * higienizado. A linha de comando nunca é incluída (poderia conter segredos).
 */
class RcloneException extends RuntimeException
{
    public function __construct(
        string $userMessage,
        public readonly string $reason = 'unknown',
        public readonly string $detail = '',
        public readonly ?int $exitCode = null,
    ) {
        parent::__construct($userMessage);
    }

    public static function fromOutput(string $stderr, ?int $exitCode): self
    {
        $clean = Redactor::clean($stderr);
        $detail = Redactor::summary($clean);

        [$reason, $message] = match (true) {
            self::has($clean, ['invalid_grant', 'expired or revoked', 'Token has been expired']) => [
                'auth_revoked', 'A autorização desta conta Google foi revogada ou expirou. Conecte a conta novamente.',
            ],
            self::has($clean, ['storageQuotaExceeded', 'storage quota has been exceeded', 'quotaExceeded']) => [
                'no_space', 'A conta Google está sem espaço disponível.',
            ],
            self::has($clean, ['rateLimitExceeded', 'userRateLimitExceeded', 'Rate Limit Exceeded']) => [
                'rate_limited', 'O Google limitou temporariamente as requisições. Tente novamente em alguns minutos.',
            ],
            self::has($clean, ['unable to decrypt', 'couldn\'t decrypt', 'unable to read obscured', 'password is required', 'config file is encrypted', 'decrypt configuration']) => [
                'config_locked', 'A configuração protegida do Rclone não pôde ser aberta. Inicie o Drive Central pelo aplicativo Drive Central.',
            ],
            self::has($clean, ['didn\'t find section in config file', 'not found in config file']) => [
                'remote_missing', 'Esta conta não foi encontrada na configuração do Rclone.',
            ],
            self::has($clean, ['address already in use', 'bind: ']) => [
                'port_busy', 'A porta 53682, usada na autorização do Google, está ocupada. Feche outros assistentes de conexão e tente de novo.',
            ],
            self::has($clean, ['no such host', 'i/o timeout', 'dial tcp', 'connection refused', 'network is unreachable', 'TLS handshake']) => [
                'network', 'Sem conexão com o Google. Verifique a internet e tente novamente.',
            ],
            self::has($clean, ["Auth state doesn't match"]) => [
                'auth_interrupted', 'A autorização foi interrompida por uma resposta inválida no endereço local (outra página ou programa acessou o link). Tente conectar de novo.',
            ],
            self::has($clean, ['object not found', 'directory not found', 'error reading source root directory']) => [
                'not_found', 'O arquivo não foi encontrado no Google Drive.',
            ],
            self::has($clean, ['access_denied', 'failed to get token', 'oauth2: cannot fetch token']) => [
                'auth_denied', 'A autorização foi negada ou não foi concluída no Google.',
            ],
            default => ['unknown', 'O Rclone retornou um erro'.($exitCode !== null ? " (código {$exitCode})" : '').'.'],
        };

        return new self($message, $reason, $detail, $exitCode);
    }

    /**
     * @param  list<string>  $needles
     */
    private static function has(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (stripos($haystack, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    public function forStorage(): string
    {
        $text = $this->getMessage();

        if ($this->reason === 'unknown' && $this->detail !== '') {
            $text .= ' Detalhe: '.$this->detail;
        }

        return mb_strimwidth($text, 0, 490, '…');
    }
}
