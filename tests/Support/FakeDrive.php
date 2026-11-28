<?php

namespace Tests\Support;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Google Drive simulado (SOMENTE para a suíte de testes): guarda arquivos por
 * remote e caminho e responde aos subcomandos do Rclone usados pelo app.
 * O app real sempre executa o Rclone de verdade.
 */
class FakeDrive
{
    /** @var array<string, array<string, array{size: int, id: string, content: string}>> */
    public array $files = [];

    /** @var list<list<string>> */
    public array $calls = [];

    public string $owner = 'dono@example.com';

    public function __construct(public string $about = '{"total":1000000,"used":0,"free":1000000}') {}

    public static function install(): self
    {
        $drive = new self;

        Process::fake(fn (PendingProcess $p) => $drive->handle(array_values((array) $p->command)));

        return $drive;
    }

    public function put(string $remote, string $path, string $content = 'x', ?string $id = null): string
    {
        $id ??= 'id'.substr(md5($remote.$path.microtime()), 0, 16);
        $this->files[$remote][$path] = ['size' => strlen($content), 'id' => $id, 'content' => $content];

        return $id;
    }

    public function has(string $remote, string $path): bool
    {
        return isset($this->files[$remote][$path]);
    }

    /**
     * @param  list<string>  $cmd
     */
    public function handle(array $cmd)
    {
        $this->calls[] = $cmd;
        $sub = rcloneSubcommand($cmd);
        $targets = array_values(array_filter($cmd, fn ($a) => preg_match('/^gdrive\d{2}(tmp)?:/', $a) === 1));
        [$remote, $path] = isset($targets[0]) ? explode(':', $targets[0], 2) : ['', ''];

        return match ($sub) {
            'about' => Process::result(output: $this->about),
            'lsjson' => isset($this->files[$remote][$path])
                ? Process::result(output: json_encode([
                    'Path' => basename($path), 'Name' => basename($path),
                    'Size' => $this->files[$remote][$path]['size'],
                    'ID' => $this->files[$remote][$path]['id'],
                    'Metadata' => ['owner' => $this->owner],
                ]))
                : Process::result(errorOutput: 'ERROR : object not found', exitCode: 3),
            'copyto' => $this->copyTo($cmd, $remote, $path),
            'moveto' => $this->moveTo($targets),
            'deletefile' => $this->delete($remote, $path),
            'touch' => tap(Process::result(), fn () => $this->put($remote, $path, '')),
            'lsf' => Process::result(output: implode("\n", $this->namesIn($remote, $path))),
            'cat' => isset($this->files[$remote][$path])
                ? Process::result(output: $this->files[$remote][$path]['content'])
                : Process::result(errorOutput: 'object not found', exitCode: 3),
            default => Process::result(),
        };
    }

    /**
     * @param  list<string>  $cmd
     */
    private function copyTo(array $cmd, string $remote, string $path)
    {
        $source = $cmd[array_search('copyto', $cmd, true) + 1];
        $this->put($remote, $path, (string) file_get_contents($source));

        return Process::result();
    }

    /**
     * @param  list<string>  $targets
     */
    private function moveTo(array $targets)
    {
        [$remote, $from] = explode(':', $targets[0], 2);
        [, $to] = explode(':', $targets[1], 2);

        if (! isset($this->files[$remote][$from])) {
            return Process::result(errorOutput: 'object not found', exitCode: 3);
        }

        $this->files[$remote][$to] = $this->files[$remote][$from];
        unset($this->files[$remote][$from]);

        return Process::result();
    }

    private function delete(string $remote, string $path)
    {
        if (! isset($this->files[$remote][$path])) {
            return Process::result(errorOutput: 'object not found', exitCode: 4);
        }

        unset($this->files[$remote][$path]);

        return Process::result();
    }

    /**
     * @return list<string>
     */
    private function namesIn(string $remote, string $dir): array
    {
        $names = [];

        foreach (array_keys($this->files[$remote] ?? []) as $p) {
            if (dirname($p) === $dir) {
                $names[] = basename($p);
            }
        }

        return $names;
    }
}
