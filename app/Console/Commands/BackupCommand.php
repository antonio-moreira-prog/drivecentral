<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use ZipArchive;

/**
 * Backup local de banco + configuração do Rclone + chaves da aplicação.
 *
 * NÃO inclui o conteúdo dos arquivos (que está no Google Drive). O
 * rclone.conf vai como está no disco (criptografado quando o launcher
 * fornece a senha via DPAPI).
 */
#[Signature('drivecentral:backup {--if-pending-migrations : Só faz backup se houver migrations pendentes} {--keep=14 : Quantos backups manter}')]
#[Description('Gera backup do banco e da configuração em DriveCentral\\backups')]
class BackupCommand extends Command
{
    public function handle(): int
    {
        if ($this->option('if-pending-migrations') && ! $this->hasPendingMigrations()) {
            $this->info('Nenhuma migration pendente; backup não necessário.');

            return self::SUCCESS;
        }

        $dir = (string) config('drivecentral.backups_path');

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            $this->error('Pasta de backups indisponível.');

            return self::FAILURE;
        }

        $stamp = now()->format('Ymd-His');
        $dumpFile = sys_get_temp_dir()."/drivecentral-{$stamp}.sql";

        if (! $this->dumpDatabase($dumpFile)) {
            return self::FAILURE;
        }

        $zipPath = "{$dir}/drivecentral-backup-{$stamp}.zip";
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            @unlink($dumpFile);
            $this->error('Não foi possível criar o arquivo de backup.');

            return self::FAILURE;
        }

        $zip->addFile($dumpFile, 'database.sql');

        $rcloneConf = (string) config('drivecentral.rclone.config');

        if (is_file($rcloneConf)) {
            $zip->addFile($rcloneConf, 'rclone/rclone.conf');
        }

        $secretsDir = (string) config('drivecentral.secrets_path');

        foreach (['app_key', 'db_password', 'db_root_password'] as $secret) {
            if ($secretsDir !== '' && is_file("{$secretsDir}/{$secret}")) {
                $zip->addFile("{$secretsDir}/{$secret}", "secrets/{$secret}");
            }
        }

        $zip->addFromString('LEIA-ME.txt', implode("\n", [
            'Backup do Drive Central gerado em '.now()->toDateTimeString(),
            '',
            'Contém: banco de dados (lista de arquivos, pastas, contas), configuração do Rclone',
            '(autorizações Google, criptografada quando iniciado pelo aplicativo) e chaves locais.',
            'NÃO contém o conteúdo dos arquivos: eles estão nas contas Google.',
            'Guarde este arquivo em local seguro: ele dá acesso às suas contas conectadas.',
        ]));

        $zip->close();
        @unlink($dumpFile);
        @chmod($zipPath, 0600);

        $this->prune($dir, max(1, (int) $this->option('keep')));

        $this->info("Backup criado: {$zipPath}");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $target): bool
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}");

        if (($db['driver'] ?? null) === 'sqlite') {
            return copy((string) $db['database'], $target);
        }

        // Senha via variável de ambiente (não aparece na lista de processos).
        $result = Process::timeout(600)
            ->env(['MYSQL_PWD' => (string) $db['password']])
            ->run([
                'mariadb-dump',
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--user='.$db['username'],
                '--single-transaction',
                '--skip-ssl',
                '--result-file='.$target,
                (string) $db['database'],
            ]);

        if (! $result->successful()) {
            $this->error('Falha ao exportar o banco de dados.');

            return false;
        }

        return true;
    }

    /**
     * Mantém apenas os N backups mais recentes (nunca apaga outros arquivos).
     */
    private function prune(string $dir, int $keep): void
    {
        $files = glob($dir.'/drivecentral-backup-*.zip') ?: [];
        rsort($files);

        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    private function hasPendingMigrations(): bool
    {
        Artisan::call('migrate:status', ['--pending' => true]);

        return str_contains(Artisan::output(), 'Pending');
    }
}
