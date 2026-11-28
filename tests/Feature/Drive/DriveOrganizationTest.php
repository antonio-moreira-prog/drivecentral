<?php

use App\Enums\AccountStatus;
use App\Models\Folder;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Accounts\AccountIdentity;
use App\Services\Storage\RemotePaths;
use Tests\Support\FakeDrive;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->drive = FakeDrive::install();
    $this->account = GoogleAccount::factory()->create(['remote_name' => 'gdrive01']);
});

function fileIn(GoogleAccount $account, FakeDrive $drive, string $name, ?Folder $folder = null, string $content = 'conteudo'): StoredFile
{
    $file = StoredFile::factory()->for($account, 'account')->create([
        'name' => $name,
        'folder_id' => $folder?->id,
        'size' => strlen($content),
        'drive_file_id' => null,
    ]);
    $file->forceFill(['remote_path' => RemotePaths::forFile($file->load('folder'))])->save();
    $drive->put($account->remote_name, $file->remote_path, $content);

    return $file;
}

test('files from older versions (UUID names) are migrated to their real names and folders', function () {
    $folder = Folder::query()->create(['name' => 'Testte']);
    $file = StoredFile::factory()->for($this->account, 'account')->create([
        'name' => 'Carretas_Qualificacao_Profissional_Rafael.docx',
        'folder_id' => $folder->id,
        'size' => 8,
        'drive_file_id' => null,
    ]);
    $legacy = RemotePaths::legacyForUuid($file->uuid);
    $file->forceFill(['remote_path' => $legacy])->save();
    $id = $this->drive->put('gdrive01', $legacy, 'conteudo');

    $this->artisan('drivecentral:sync-remote-paths')->assertSuccessful();

    $file->refresh();
    expect($file->remote_path)->toBe('DriveCentral/Testte/Carretas_Qualificacao_Profissional_Rafael.docx')
        ->and($this->drive->has('gdrive01', $legacy))->toBeFalse()
        ->and($this->drive->has('gdrive01', $file->remote_path))->toBeTrue()
        ->and($file->drive_file_id)->toBe($id);

    // Idempotente: rodar de novo não move nada.
    $before = count($this->drive->calls);
    $this->artisan('drivecentral:sync-remote-paths')->assertSuccessful();
    expect(collect(array_slice($this->drive->calls, $before))->contains(fn ($c) => rcloneSubcommand($c) === 'moveto'))->toBeFalse();
});

test('renaming and moving a file renames and moves it in Google Drive', function () {
    $docs = Folder::query()->create(['name' => 'Documentos']);
    $file = fileIn($this->account, $this->drive, 'rascunho.txt');

    $this->patch(route('files.update', $file), ['name' => 'Relatório final.txt'])->assertRedirect();
    expect($file->refresh()->remote_path)->toBe('DriveCentral/Relatório final.txt');

    $this->patch(route('files.update', $file), ['folder_id' => $docs->id])->assertRedirect();
    expect($file->refresh()->remote_path)->toBe('DriveCentral/Documentos/Relatório final.txt')
        ->and($this->drive->has('gdrive01', 'DriveCentral/Documentos/Relatório final.txt'))->toBeTrue()
        ->and($this->drive->has('gdrive01', 'DriveCentral/rascunho.txt'))->toBeFalse();
});

test('renaming a folder moves every file inside it (including subfolders) in Google Drive', function () {
    $escola = Folder::query()->create(['name' => 'Escola']);
    $ano = Folder::query()->create(['name' => '2024', 'parent_id' => $escola->id]);
    $a = fileIn($this->account, $this->drive, 'prova.pdf', $escola);
    $b = fileIn($this->account, $this->drive, 'notas.xlsx', $ano);

    $this->patch(route('folders.update', $escola), ['name' => 'Faculdade'])->assertRedirect();

    expect($a->refresh()->remote_path)->toBe('DriveCentral/Faculdade/prova.pdf')
        ->and($b->refresh()->remote_path)->toBe('DriveCentral/Faculdade/2024/notas.xlsx')
        ->and(array_keys($this->drive->files['gdrive01']))->not->toContain('DriveCentral/Escola/prova.pdf');
});

test('moving never overwrites another file with the same name in Google Drive', function () {
    $file = fileIn($this->account, $this->drive, 'a.txt');
    $this->drive->put('gdrive01', 'DriveCentral/b.txt', 'arquivo-do-usuario');

    $this->patch(route('files.update', $file), ['name' => 'b.txt'])->assertRedirect();

    expect($file->refresh()->name)->toBe('b.txt')
        ->and($file->remote_path)->toBe('DriveCentral/b (2).txt')
        ->and($this->drive->files['gdrive01']['DriveCentral/b.txt']['content'])->toBe('arquivo-do-usuario');
});

test('preview serves safe types inline, sandboxed, with range support', function () {
    $file = fileIn($this->account, $this->drive, 'foto.png', null, 'PNGDATA0123456789');

    $response = $this->get(route('files.preview', $file));
    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox');

    $partial = $this->get(route('files.preview', $file), ['Range' => 'bytes=3-6']);
    $partial->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 3-6/17')
        ->assertHeader('Content-Length', '4');

    $this->get(route('files.preview', $file), ['Range' => 'bytes=99-'])->assertStatus(416);
});

test('html, svg and other active content are never rendered inside the app', function (string $name) {
    $file = fileIn($this->account, $this->drive, $name, null, '<script>alert(1)</script>');

    $this->get(route('files.preview', $file))->assertStatus(415);
})->with(['pagina.html', 'imagem.svg', 'script.js', 'documento.docx']);

test('open in Google Drive redirects to the Google viewer in the right account', function () {
    $this->account->forceFill(['email' => 'pessoa@gmail.com'])->save();
    $file = fileIn($this->account, $this->drive, 'contrato.docx');
    $id = $this->drive->files['gdrive01'][$file->remote_path]['id'];

    $this->get(route('files.drive', $file))
        ->assertRedirect("https://drive.google.com/file/d/{$id}/view?authuser=pessoa%40gmail.com");

    expect($file->refresh()->drive_file_id)->toBe($id);
});

test('legacy identity markers are migrated and the account email is filled from the owner', function () {
    $this->account->forceFill(['email' => null, 'status' => AccountStatus::Connected])->save();
    $this->drive->owner = 'Dono.Real@gmail.com';
    $this->drive->put('gdrive01', RemotePaths::legacyMarker($this->account->uuid), '');

    expect(app(AccountIdentity::class)->verify($this->account))->toBeTrue()
        ->and($this->drive->has('gdrive01', RemotePaths::marker($this->account->uuid)))->toBeTrue()
        ->and($this->drive->has('gdrive01', RemotePaths::legacyMarker($this->account->uuid)))->toBeFalse()
        ->and($this->account->refresh()->email)->toBe('dono.real@gmail.com');
});
