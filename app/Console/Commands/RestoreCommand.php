<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use ZipArchive;

/**
 * Restaura um backup gerado por drivecentral:backup.
 *
 * OPERAÇÃO DESTRUTIVA: substitui o banco atual e o rclone.conf. Antes de
 * restaurar, um backup do estado atual é criado automaticamente.
 */
#[Signature('drivecentral:restore {file : Nome do arquivo .zip na pasta de backups}')]
#[Description('Restaura banco e configuração a partir de um backup (pede confirmação)')]
class RestoreCommand extends Command
{
    public function handle(): int
    {
        $dir = realpath((string) config('drivecentral.backups_path')) ?: '';
        $name = basename((string) $this->argument('file'));
        $path = $dir.DIRECTORY_SEPARATOR.$name;

        if ($dir === '' || ! preg_match('/^drivecentral-backup-[0-9-]+\.zip$/', $name) || ! is_file($path)) {
            $this->error('Backup não encontrado na pasta de backups.');

            return self::FAILURE;
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true || $zip->locateName('database.sql') === false) {
            $this->error('Arquivo de backup inválido.');

            return self::FAILURE;
        }

        $this->warn('Isto vai SUBSTITUIR a lista de arquivos, pastas e contas atual pelo conteúdo do backup.');
        $this->warn('Os arquivos que estão no Google Drive não são alterados.');

        if ($this->ask('Digite RESTAURAR para continuar') !== 'RESTAURAR') {
            $this->info('Cancelado.');

            return self::FAILURE;
        }

        $this->info('Criando backup do estado atual antes de restaurar...');
        Artisan::call('drivecentral:backup', ['--keep' => 50]);

        $sql = (string) $zip->getFromName('database.sql');
        $conf = $zip->getFromName('rclone/rclone.conf');
        $zip->close();

        $db = config('database.connections.'.config('database.default'));

        $result = Process::timeout(1800)
            ->env(['MYSQL_PWD' => (string) $db['password']])
            ->input($sql)
            ->run([
                'mariadb',
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--user='.$db['username'],
                '--skip-ssl',
                (string) $db['database'],
            ]);

        if (! $result->successful()) {
            $this->error('Falha ao importar o banco. O backup automático do estado anterior está na pasta de backups.');

            return self::FAILURE;
        }

        if (is_string($conf) && $conf !== '') {
            $target = (string) config('drivecentral.rclone.config');

            if (is_file($target)) {
                copy($target, $target.'.antes-da-restauracao');
            }

            file_put_contents($target, $conf);
            @chmod($target, 0600);
        }

        Artisan::call('migrate', ['--force' => true]);

        $this->info('Restauração concluída. Reinicie o Drive Central pelo aplicativo.');

        return self::SUCCESS;
    }
}
