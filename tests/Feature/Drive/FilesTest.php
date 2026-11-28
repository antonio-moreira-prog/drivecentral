<?php

use App\Enums\FileStatus;
use App\Models\Folder;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeDrive;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('download streams the file from rclone as an attachment', function () {
    $file = StoredFile::factory()->create(['name' => 'relatório final.pdf', 'size' => 11]);

    $calls = fakeRclone(['cat' => Process::result(output: 'hello world')]);

    $response = $this->get(route('files.download', $file));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->toContain("filename*=utf-8''relat%C3%B3rio%20final.pdf")
        // O fake de processo do Laravel acrescenta "\n" ao fim da saída.
        ->and(rtrim($response->streamedContent(), "\n"))->toBe('hello world')

        ->and(end($calls[0]))->toBe($file->account->remote_name.':'.$file->remote_path);
});

test('files not yet available cannot be downloaded', function () {
    $file = StoredFile::factory()->status(FileStatus::Transferring)->create();
    fakeRclone([]);

    $this->get(route('files.download', $file))->assertRedirect();
    Process::assertNothingRan();
});

test('trash, restore and permanent delete', function () {
    $account = GoogleAccount::factory()->create(['quota_used' => 5000, 'quota_free' => 1000]);
    $file = StoredFile::factory()->for($account, 'account')->create(['size' => 100, 'name' => 'nota.pdf', 'remote_path' => 'DriveCentral/nota.pdf']);
    $drive = FakeDrive::install();
    $drive->put($account->remote_name, 'DriveCentral/nota.pdf', str_repeat('x', 100));

    $this->post(route('files.trash', $file))->assertRedirect();
    expect($file->refresh()->trashed_at)->not->toBeNull()
        // No Google, vai para a lixeira interna do Drive Central (não é apagado).
        ->and($file->remote_path)->toStartWith('DriveCentral/.drivecentral/lixeira/')
        ->and($drive->has($account->remote_name, 'DriveCentral/nota.pdf'))->toBeFalse()
        ->and($drive->has($account->remote_name, $file->remote_path))->toBeTrue();

    $this->get(route('files.index'))->assertInertia(fn (Assert $p) => $p->has('files', 0));
    $this->get(route('trash.index'))->assertInertia(fn (Assert $p) => $p->has('files', 1));

    $this->post(route('files.restore', $file))->assertRedirect();
    expect($file->refresh()->trashed_at)->toBeNull()
        ->and($file->remote_path)->toBe('DriveCentral/nota.pdf')
        ->and($drive->has($account->remote_name, 'DriveCentral/nota.pdf'))->toBeTrue();

    // Exclusão definitiva só a partir da lixeira.
    $this->delete(route('files.destroy', $file))->assertRedirect();
    expect(StoredFile::query()->count())->toBe(1)
        ->and(collect($drive->calls)->contains(fn ($c) => rcloneSubcommand($c) === 'deletefile'))->toBeFalse();

    $this->post(route('files.trash', $file));
    $trashPath = $file->refresh()->remote_path;
    $this->delete(route('files.destroy', $file))->assertRedirect();

    $delete = collect($drive->calls)->first(fn ($c) => rcloneSubcommand($c) === 'deletefile');
    expect(StoredFile::query()->count())->toBe(0)
        ->and($delete)->toContain('--drive-use-trash=false')
        ->and(end($delete))->toBe($account->remote_name.':'.$trashPath)
        ->and($drive->files[$account->remote_name] ?? [])->toBeEmpty()
        ->and($account->refresh()->quota_free)->toBe(1100);
});

test('a file already missing in Drive is still removed', function () {
    $file = StoredFile::factory()->create(['trashed_at' => now()]);
    FakeDrive::install(); // vazio: o arquivo não existe mais no Google

    $this->delete(route('files.destroy', $file));

    expect(StoredFile::query()->count())->toBe(0);
});

test('a failed remote delete keeps the record', function () {
    $file = StoredFile::factory()->create(['trashed_at' => now()]);
    fakeRclone(['deletefile' => Process::result(errorOutput: 'dial tcp: i/o timeout', exitCode: 1)]);

    try {
        $this->delete(route('files.destroy', $file));
    } catch (Throwable) {
        // job síncrono nos testes relança a exceção
    }

    expect(StoredFile::query()->count())->toBe(1);
});

test('virtual folders: create, nest, move file, refuse cycles and non empty delete', function () {
    $this->post(route('folders.store'), ['name' => 'Documentos'])->assertRedirect();
    $docs = Folder::query()->sole();

    $this->post(route('folders.store'), ['name' => 'Fiscal', 'parent_id' => $docs->id]);
    $fiscal = Folder::query()->where('name', 'Fiscal')->sole();

    // Mover a pasta pai para dentro da filha é recusado.
    $this->patch(route('folders.update', $docs), ['parent_id' => $fiscal->id]);
    expect($docs->refresh()->parent_id)->toBeNull();

    $file = StoredFile::factory()->create();
    $this->patch(route('files.update', $file), ['folder_id' => $fiscal->id]);
    expect($file->refresh()->folder_id)->toBe($fiscal->id);

    $this->delete(route('folders.destroy', $fiscal));
    expect(Folder::query()->whereKey($fiscal->id)->exists())->toBeTrue();

    $this->get(route('files.folder', $fiscal))->assertInertia(fn (Assert $p) => $p
        ->component('files/Index')
        ->has('files', 1)
        ->where('breadcrumbs.0.name', 'Documentos')
        ->where('breadcrumbs.1.name', 'Fiscal'));
});

test('names are sanitized and made unique', function () {
    StoredFile::factory()->create(['name' => 'nota.pdf', 'folder_id' => null]);
    $other = StoredFile::factory()->create(['name' => 'x.pdf', 'folder_id' => null]);

    $this->patch(route('files.update', $other), ['name' => '  nota.pdf  ']);
    expect($other->refresh()->name)->toBe('nota (2).pdf');

    $this->patch(route('files.update', $other), ['name' => "a/b\\c\x07.txt"]);
    expect($other->refresh()->name)->toBe('a-b-c.txt');

    $this->patch(route('files.update', $other), ['name' => '..'])->assertSessionHasErrors('name');
});

test('requests with a foreign host header are rejected (DNS rebinding)', function () {
    $this->app['env'] = 'production';

    $this->get('http://evil.example.com/files')->assertStatus(400);
});
