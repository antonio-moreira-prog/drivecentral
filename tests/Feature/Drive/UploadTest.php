<?php

use App\Enums\FileStatus;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeDrive;

beforeEach(function () {
    $this->staging = storage_path('framework/testing/staging-'.bin2hex(random_bytes(4)));
    config([
        'drivecentral.uploads.staging_path' => $this->staging,
        'drivecentral.uploads.account_free_margin' => 0,
        'drivecentral.uploads.staging_free_margin' => 0,
        'drivecentral.uploads.chunk_size' => 8,
    ]);
    $this->user = User::factory()->create();
});

afterEach(function () {
    File::deleteDirectory($this->staging);
});

function sendChunk($test, StoredFile|string $file, int $offset, string $bytes)
{
    $uuid = $file instanceof StoredFile ? $file->uuid : $file;

    return $test->call('POST', "/uploads/{$uuid}/chunk?offset={$offset}", [], [], [], [
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json',
    ], $bytes);
}

test('full chunked upload reaches Google Drive through rclone', function () {
    $account = GoogleAccount::factory()->free(10_000)->create();
    $content = 'Olá Drive Central!'; // 19 bytes -> 3 partes de 8

    $drive = FakeDrive::install();

    $init = $this->actingAs($this->user)->postJson('/uploads', [
        'name' => '../../etc/passwd; rm -rf /.txt',
        'size' => strlen($content),
        'mime_type' => 'text/plain',
    ])->assertCreated();

    $uuid = $init->json('file.id');
    $file = StoredFile::query()->where('uuid', $uuid)->sole();

    expect($file->google_account_id)->toBe($account->id)
        ->and($file->name)->not->toContain('/')
        // Nome higienizado: sem barras, sem ".." como segmento, nada de shell.
        ->and($file->remote_path)->toBe('DriveCentral/'.$file->name)
        ->and($file->remote_path)->not->toContain('/../');

    foreach (str_split($content, 8) as $i => $part) {
        sendChunk($this, $file, $i * 8, $part)->assertOk();
    }

    $this->postJson("/uploads/{$uuid}/complete")->assertOk();

    $file->refresh();
    expect($file->status)->toBe(FileStatus::Available)
        ->and($file->uploaded_at)->not->toBeNull()
        ->and(file_exists($file->stagingPath()))->toBeFalse();

    $copy = collect($drive->calls)->first(fn ($c) => in_array('copyto', $c, true));
    expect($copy)->toContain($account->remote_name.':'.$file->remote_path)
        ->and($copy)->toContain('--ask-password=false')
        // Conteúdo chegou ao Google com o nome real e o ID foi guardado.
        ->and($drive->files[$account->remote_name][$file->remote_path]['content'])->toBe($content)
        ->and($file->drive_file_id)->toBe($drive->files[$account->remote_name][$file->remote_path]['id']);
});

test('an upload never overwrites a file that already exists in Google Drive', function () {
    $account = GoogleAccount::factory()->free(10_000)->create();
    $drive = FakeDrive::install();
    $drive->put($account->remote_name, 'DriveCentral/nota.pdf', 'arquivo-original-do-usuario');

    $uuid = $this->actingAs($this->user)->postJson('/uploads', ['name' => 'nota.pdf', 'size' => 4])->json('file.id');
    sendChunk($this, $uuid, 0, 'novo')->assertOk();
    $this->postJson("/uploads/{$uuid}/complete")->assertOk();

    $file = StoredFile::query()->where('uuid', $uuid)->sole();
    expect($file->status)->toBe(FileStatus::Available)
        ->and($file->remote_path)->toBe('DriveCentral/nota (2).pdf')
        ->and($drive->files[$account->remote_name]['DriveCentral/nota.pdf']['content'])->toBe('arquivo-original-do-usuario');
});

test('out of order chunks are rejected and duplicate chunks are idempotent', function () {
    GoogleAccount::factory()->free(10_000)->create();

    $uuid = $this->actingAs($this->user)->postJson('/uploads', ['name' => 'a.txt', 'size' => 16])->json('file.id');

    sendChunk($this, $uuid, 8, '12345678')->assertStatus(409)->assertJson(['received_bytes' => 0]);
    sendChunk($this, $uuid, 0, '12345678')->assertOk()->assertJson(['received_bytes' => 8]);
    sendChunk($this, $uuid, 0, '12345678')->assertOk()->assertJson(['received_bytes' => 8]);
});

test('oversized chunks are refused', function () {
    GoogleAccount::factory()->free(10_000)->create();

    $uuid = $this->actingAs($this->user)->postJson('/uploads', ['name' => 'a.txt', 'size' => 20])->json('file.id');

    sendChunk($this, $uuid, 0, str_repeat('x', 9))->assertStatus(413);
    expect(StoredFile::query()->where('uuid', $uuid)->value('received_bytes'))->toBe(0);
});

test('cannot complete an incomplete upload', function () {
    GoogleAccount::factory()->free(10_000)->create();

    $uuid = $this->actingAs($this->user)->postJson('/uploads', ['name' => 'a.txt', 'size' => 16])->json('file.id');
    sendChunk($this, $uuid, 0, '12345678');

    $this->postJson("/uploads/{$uuid}/complete")->assertStatus(409);
});

test('upload is refused when no account has space', function () {
    GoogleAccount::factory()->free(10)->create();

    $this->actingAs($this->user)
        ->postJson('/uploads', ['name' => 'big.iso', 'size' => 11])
        ->assertStatus(507)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'Nenhuma conta Google'));

    expect(StoredFile::query()->count())->toBe(0);
});

test('upload is refused when local disk lacks space for staging', function () {
    GoogleAccount::factory()->free(PHP_INT_MAX)->create();
    config(['drivecentral.uploads.staging_free_margin' => PHP_INT_MAX - 10]);

    $this->actingAs($this->user)
        ->postJson('/uploads', ['name' => 'a.bin', 'size' => 5])
        ->assertStatus(507);
});

test('files larger than the configured maximum are rejected', function () {
    config(['drivecentral.uploads.max_file_size' => 100]);
    GoogleAccount::factory()->free(10_000)->create();

    $this->actingAs($this->user)
        ->postJson('/uploads', ['name' => 'a.bin', 'size' => 101])
        ->assertUnprocessable();
});

test('a failed transfer keeps the staging file and can be retried', function () {
    GoogleAccount::factory()->free(10_000)->create();

    fakeRclone([
        'copyto' => Process::result(errorOutput: 'ERROR : Failed to copy: googleapi: Error 403: The user\'s Drive storage quota has been exceeded., storageQuotaExceeded', exitCode: 1),
        'about' => Process::result(output: aboutJson(100, 100, 0)),
    ]);

    $uuid = $this->actingAs($this->user)->postJson('/uploads', ['name' => 'a.txt', 'size' => 4])->json('file.id');
    sendChunk($this, $uuid, 0, 'abcd')->assertOk();
    $this->postJson("/uploads/{$uuid}/complete")->assertOk();

    $file = StoredFile::query()->where('uuid', $uuid)->sole();
    expect($file->status)->toBe(FileStatus::Failed)
        ->and($file->error)->toContain('sem espaço')
        ->and(file_exists($file->stagingPath()))->toBeTrue();

    // A conta foi reconsultada e agora está cheia: o retry encontra outra.
    $other = GoogleAccount::factory()->free(10_000)->create();
    FakeDrive::install();

    $this->post("/files/{$uuid}/retry")->assertRedirect();

    $file->refresh();
    expect($file->status)->toBe(FileStatus::Available)
        ->and($file->google_account_id)->toBe($other->id);
});
