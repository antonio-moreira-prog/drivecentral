<?php

namespace App\Services\Accounts;

/**
 * Encaminhador do callback OAuth: Windows 127.0.0.1:53682 -> container
 * :53683 -> Rclone 127.0.0.1:53682.
 *
 * Diferente de um encaminhador TCP cego (socat), ele só repassa ao Rclone
 * requisições GET para "/auth" ou "/" que tragam exatamente o `state` desta
 * sessão. Qualquer outra (outra página do navegador, outro programa local,
 * favicon, pré-conexões) recebe 400 sem tocar no Rclone - assim um acesso
 * indevido não consegue mais interromper uma conexão em andamento.
 */
class OAuthCallbackProxy
{
    private const MAX_HEADER_BYTES = 16384;

    private const CLIENT_TIMEOUT = 10;

    public function __construct(
        private readonly string $state,
        private readonly int $listenPort,
        private readonly int $targetPort,
    ) {}

    /**
     * Decide se a linha de requisição HTTP pode ser repassada ao Rclone.
     */
    public static function isAllowed(string $requestLine, string $state): bool
    {
        if ($state === '' || preg_match('#^GET (/[^\s]*) HTTP/1\.[01]$#', $requestLine, $m) !== 1) {
            return false;
        }

        $parts = parse_url($m[1]);

        if ($parts === false || ! in_array($parts['path'] ?? '', ['/auth', '/'], true)) {
            return false;
        }

        parse_str($parts['query'] ?? '', $query);

        return isset($query['state']) && is_string($query['state']) && hash_equals($state, $query['state']);
    }

    /**
     * Atende conexões até o prazo. Cada cliente é tratado assim que envia os
     * cabeçalhos completos; conexões ociosas não bloqueiam as demais.
     */
    public function serve(int $deadline): void
    {
        $server = @stream_socket_server("tcp://0.0.0.0:{$this->listenPort}", $errno, $error);

        if ($server === false) {
            throw new \RuntimeException("Não foi possível escutar na porta {$this->listenPort}: {$error}");
        }

        stream_set_blocking($server, false);

        /** @var array<int, array{socket: resource, buffer: string, since: int}> $clients */
        $clients = [];

        while (time() < $deadline) {
            $read = [$server];

            foreach ($clients as $client) {
                $read[] = $client['socket'];
            }

            $write = $except = null;

            if (@stream_select($read, $write, $except, 1) === false) {
                continue;
            }

            foreach ($read as $socket) {
                if ($socket === $server) {
                    if ($conn = @stream_socket_accept($server, 0)) {
                        stream_set_blocking($conn, false);
                        $clients[(int) $conn] = ['socket' => $conn, 'buffer' => '', 'since' => time()];
                    }

                    continue;
                }

                $id = (int) $socket;

                if (! isset($clients[$id])) {
                    continue;
                }

                $chunk = @fread($socket, 4096);

                if ($chunk === false || ($chunk === '' && feof($socket))) {
                    @fclose($socket);
                    unset($clients[$id]);

                    continue;
                }

                $client = $clients[$id];
                $client['buffer'] .= $chunk;
                $clients[$id] = $client;
                $buffer = $client['buffer'];

                if (str_contains($buffer, "\r\n\r\n") || strlen($buffer) > self::MAX_HEADER_BYTES) {
                    $this->handle($socket, $buffer);
                    @fclose($socket);
                    unset($clients[$id]);
                }
            }

            foreach ($clients as $id => $client) {
                if (time() - $client['since'] > self::CLIENT_TIMEOUT) {
                    @fclose($client['socket']);
                    unset($clients[$id]);
                }
            }
        }

        foreach ($clients as $client) {
            @fclose($client['socket']);
        }

        fclose($server);
    }

    /**
     * @param  resource  $client
     */
    private function handle($client, string $request): void
    {
        stream_set_blocking($client, true);

        $headerEnd = strpos($request, "\r\n\r\n");
        $requestLine = strtok($request, "\r\n") ?: '';

        if ($headerEnd === false || ! self::isAllowed($requestLine, $this->state)) {
            $this->reject($client);

            return;
        }

        $upstream = @stream_socket_client("tcp://127.0.0.1:{$this->targetPort}", $errno, $error, 5);

        if ($upstream === false) {
            $this->reject($client, 502, 'O Rclone não está aguardando autorização.');

            return;
        }

        // Uma requisição por conexão: força "Connection: close".
        $lines = explode("\r\n", substr($request, 0, $headerEnd));
        $lines = array_values(array_filter($lines, fn (string $l) => stripos($l, 'connection:') !== 0 && stripos($l, 'keep-alive:') !== 0));
        $lines[] = 'Connection: close';

        fwrite($upstream, implode("\r\n", $lines)."\r\n\r\n");
        stream_set_timeout($upstream, 30);

        while (! feof($upstream)) {
            $data = fread($upstream, 8192);

            if ($data === false || ($data === '' && stream_get_meta_data($upstream)['timed_out'])) {
                break;
            }

            fwrite($client, $data);
        }

        fclose($upstream);
    }

    /**
     * @param  resource  $client
     */
    private function reject($client, int $status = 400, string $message = 'Requisição recusada pelo Drive Central.'): void
    {
        $reason = $status === 400 ? 'Bad Request' : 'Bad Gateway';
        $body = $message."\n";

        @fwrite($client, "HTTP/1.1 {$status} {$reason}\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\nCache-Control: no-store\r\n\r\n".$body);
    }
}
