<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/**
 * Simula o executável do Rclone nos testes automatizados. Cada chave é um
 * subcomando (about, copyto, config create, ...) e o valor é o resultado.
 * Retorna a lista de comandos executados para asserções.
 *
 * IMPORTANTE: é usado apenas na suíte de testes; o app real sempre executa
 * o Rclone de verdade (não há modo "simulado" em produção).
 *
 * @param  array<string, mixed>  $handlers
 * @return ArrayObject<int, list<string>>
 */
function fakeRclone(array $handlers): ArrayObject
{
    $calls = new ArrayObject;

    Process::fake(function (PendingProcess $process) use ($handlers, $calls) {
        $command = is_array($process->command) ? array_values($process->command) : [$process->command];
        $calls[] = $command;

        $key = rcloneSubcommand($command);
        $handler = $handlers[$key] ?? $handlers['*'] ?? Process::result();

        return $handler instanceof Closure ? $handler($command) : $handler;
    });

    return $calls;
}

/**
 * @param  list<string>  $command
 */
function rcloneSubcommand(array $command): string
{
    $known = ['about', 'copyto', 'moveto', 'rmdirs', 'lsjson', 'deletefile', 'touch', 'lsf', 'cat', 'listremotes', 'version'];

    foreach ($command as $i => $arg) {
        if ($arg === 'config') {
            return 'config '.($command[$i + 1] ?? '');
        }

        if (in_array($arg, $known, true)) {
            return $arg;
        }
    }

    return basename((string) ($command[0] ?? ''));
}

function aboutJson(int $total, int $used, int $free): string
{
    return json_encode(['total' => $total, 'used' => $used, 'free' => $free, 'trashed' => 0]);
}
