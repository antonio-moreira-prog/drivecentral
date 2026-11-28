<?php

use App\Services\Rclone\Quota;
use App\Services\Rclone\RcloneException;
use App\Services\Rclone\RcloneRunner;
use App\Services\Rclone\Redactor;
use App\Services\Storage\RemotePaths;

test('remote names and paths are allowlisted', function (string $remote, string $path) {
    (new RcloneRunner)->target($remote, $path);
})->with([
    ['gdrive01; rm -rf /', 'DriveCentral/files/ab/x'],
    ['../gdrive01', 'DriveCentral/files/ab/x'],
    ['gdrive01', 'DriveCentral/../../etc'],
    ['gdrive01', '/etc/passwd'],
    ['gdrive01', 'Outro/arquivo'],
    ['gdrive01', 'DriveCentralX/arquivo'],
    ['gdrive01', "DriveCentral/files/ab/x\n--config=/tmp/x"],
    ['gdrive01', "DriveCentral/nome\x00oculto"],
    ['gdrive01', 'DriveCentral/pasta\\..\\..\\fora'],
    ['gdrive01', 'DriveCentral//duplo'],
    ['gdrive01', 'DriveCentral/./ponto'],
    ['gdrive01', 'DriveCentral/ espaço-nas-pontas '],
    ['gdrive01', 'DriveCentral/'.str_repeat('a', 256)],
])->throws(InvalidArgumentException::class);

test('real names and folders are valid remote paths', function () {
    $runner = new RcloneRunner;

    expect($runner->target('gdrive01', 'DriveCentral/Documentos/Relatório final (v2).docx'))
        ->toBe('gdrive01:DriveCentral/Documentos/Relatório final (v2).docx')
        // Começa com "gdriveNN:", então nunca vira uma opção do Rclone.
        ->and($runner->target('gdrive01', 'DriveCentral/-v'))->toBe('gdrive01:DriveCentral/-v')
        ->and($runner->target('gdrive10', RemotePaths::marker('9f8b2c2e-1d3a-4b5c-8d7e-6f5a4b3c2d1e')))
        ->toBe('gdrive10:DriveCentral/.drivecentral/contas/9f8b2c2e-1d3a-4b5c-8d7e-6f5a4b3c2d1e');
});

test('name variants keep the extension', function () {
    expect(RemotePaths::variant('DriveCentral/Docs/nota.pdf', 2))->toBe('DriveCentral/Docs/nota (2).pdf')
        ->and(RemotePaths::variant('DriveCentral/LEIAME', 3))->toBe('DriveCentral/LEIAME (3)');
});

test('base command never uses a shell and never prompts for a password', function () {
    config(['drivecentral.rclone.binary' => 'rclone', 'drivecentral.rclone.config' => '/data/rclone/rclone.conf']);

    $cmd = (new RcloneRunner)->baseCommand();

    expect($cmd[0])->toBe('rclone')
        ->and($cmd)->toContain('--ask-password=false')
        ->and($cmd)->not->toContain('sh')
        ->and($cmd)->not->toContain('-c');
});

test('redactor removes oauth tokens and secrets', function () {
    $text = 'token = {"access_token":"ya29.a0AfH6SMBx","token_type":"Bearer","refresh_token":"1//0gLongRefresh-Token_x","expiry":"2026"} '
        .'client_secret=GOCSPX-abc123 http://127.0.0.1:53682/?state=s3cr3t&code=4/0Abc';

    $clean = Redactor::clean($text);

    expect($clean)->not->toContain('ya29.')
        ->not->toContain('1//0g')
        ->not->toContain('GOCSPX')
        ->not->toContain('4/0Abc')
        ->not->toContain('s3cr3t');
});

test('rclone errors become friendly portuguese messages without secrets', function () {
    $e = RcloneException::fromOutput('Failed: oauth2: "invalid_grant" "Token has been expired or revoked." token={"refresh_token":"1//abc"}', 1);

    expect($e->reason)->toBe('auth_revoked')
        ->and($e->getMessage())->toContain('Conecte a conta novamente')
        ->and($e->forStorage())->not->toContain('1//abc');
});

test('quota parsing tolerates missing fields', function () {
    $q = Quota::fromAboutJson(['total' => 100, 'used' => 30]);

    expect($q->free)->toBe(70)->and($q->trashed)->toBeNull();

    $unlimited = Quota::fromAboutJson(['used' => 30]);
    expect($unlimited->free)->toBeNull();
});

test('rclone messages from a real oauth abort are translated correctly', function () {
    $stderr = 'ERROR : Failed to open browser automatically (exec: "xdg-open": executable file not found in $PATH)'
        ."\nError: config failed to refresh token: Error: Auth state doesn't match";

    $e = RcloneException::fromOutput($stderr, 1);

    expect($e->reason)->toBe('auth_interrupted')
        ->and($e->getMessage())->toContain('Tente conectar de novo');
});
