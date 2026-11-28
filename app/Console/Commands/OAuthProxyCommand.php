<?php

namespace App\Console\Commands;

use App\Services\Accounts\OAuthCallbackProxy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Hidden;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Processo auxiliar iniciado pelo job de conexão (uso interno).
 */
#[Signature('drivecentral:oauth-proxy {--state= : state OAuth esperado} {--timeout=600 : segundos}')]
#[Description('Encaminhador filtrado do callback OAuth do Rclone (uso interno)')]
#[Hidden]
class OAuthProxyCommand extends Command
{
    public function handle(): int
    {
        $state = (string) $this->option('state');

        if (preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $state) !== 1) {
            $this->error('state inválido.');

            return self::FAILURE;
        }

        (new OAuthCallbackProxy(
            $state,
            (int) config('drivecentral.oauth.forward_port'),
            (int) config('drivecentral.oauth.port'),
        ))->serve(time() + max(30, (int) $this->option('timeout')));

        return self::SUCCESS;
    }
}
