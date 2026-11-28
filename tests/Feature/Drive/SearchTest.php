<?php

use App\Enums\FileStatus;
use App\Jobs\IndexAccountFiles;
use App\Models\DriveEntry;
use App\Models\Folder;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Search\DriveIndexer;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
});

/**
 * Saída no formato do `rclone lsjson -R` (um item por linha).
 *
 * @param  list<array<string, mixed>>  $items
 */
function lsjsonOutput(array $items): string
{
    return "[\n".implode(",\n", array_map(fn ($i) => json_encode($i), $items))."\n]\n";
}

function sampleDrive(): string
{
    return lsjsonOutput([
        ['Path' => 'Escola', 'Name' => 'Escola', 'Size' => -1, 'ModTime' => '2025-03-01T10:00:00Z', 'IsDir' => true, 'ID' => 'folderEscola0001'],
        ['Path' => 'Escola/2024', 'Name' => '2024', 'Size' => -1, 'ModTime' => '2025-03-01T10:00:00Z', 'IsDir' => true, 'ID' => 'folder2024000001'],
        ['Path' => 'Escola/2024/Prova Final.doc', 'Name' => 'Prova Final.doc', 'Size' => 52_000, 'ModTime' => '2025-03-02T08:30:00.123Z', 'IsDir' => false, 'ID' => 'fileProvaFinal01'],
        ['Path' => 'Avaliação de matemática.docx', 'Name' => 'Avaliação de matemática.docx', 'Size' => -1, 'ModTime' => '2025-04-01T08:30:00Z', 'IsDir' => false, 'ID' => 'fileAvaliacao001'],
        ['Path' => 'foto.jpg', 'Name' => 'foto.jpg', 'Size' => 1000, 'ModTime' => '2025-04-01T08:30:00Z', 'IsDir' => false, 'ID' => 'fileFoto00000001'],
    ]);
}

test('indexing lists the whole account except the DriveCentral folder', function () {
    $account = GoogleAccount::factory()->create(['remote_name' => 'gdrive01']);

    $calls = fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);

    expect(app(DriveIndexer::class)->index($account))->toBeTrue();

    $command = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'lsjson');
    expect($command)->toContain('-R')->toContain('--fast-list')
        ->toContain('--exclude')->toContain('/DriveCentral/**')
        ->and(end($command))->toBe('gdrive01:');

    $account->refresh();
    expect($account->index_status)->toBe('done')
        ->and($account->indexed_count)->toBe(5)
        ->and($account->index_generation)->toBe(1)
        ->and($account->indexed_at)->not->toBeNull();

    $prova = DriveEntry::query()->where('name', 'Prova Final.doc')->sole();
    expect($prova->search_name)->toBe('prova final.doc')
        ->and($prova->size)->toBe(52_000)
        ->and($prova->drive_id)->toBe('fileProvaFinal01')
        ->and($prova->parentPath())->toBe('Escola/2024');

    // Documento nativo do Google: tamanho desconhecido.
    expect(DriveEntry::query()->where('drive_id', 'fileAvaliacao001')->value('size'))->toBeNull();
});

test('reindexing replaces the previous index', function () {
    $account = GoogleAccount::factory()->create();

    fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);
    app(DriveIndexer::class)->index($account);

    fakeRclone(['lsjson' => Process::result(output: lsjsonOutput([
        ['Path' => 'novo.txt', 'Name' => 'novo.txt', 'Size' => 3, 'ModTime' => '2025-05-01T00:00:00Z', 'IsDir' => false, 'ID' => 'fileNovo00000001'],
    ]))]);
    app(DriveIndexer::class)->index($account->refresh());

    expect(DriveEntry::query()->pluck('name')->all())->toBe(['novo.txt'])
        ->and($account->refresh()->index_generation)->toBe(2);
});

test('a failed scan keeps the previous index searchable', function () {
    $account = GoogleAccount::factory()->create();

    fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);
    app(DriveIndexer::class)->index($account);

    fakeRclone(['lsjson' => Process::result(
        output: lsjsonOutput([['Path' => 'parcial.txt', 'Name' => 'parcial.txt', 'Size' => 1, 'IsDir' => false]]),
        errorOutput: 'oauth2: "invalid_grant" "Token has been expired or revoked."',
        exitCode: 1,
    )]);

    expect(app(DriveIndexer::class)->index($account->refresh()))->toBeFalse();

    $account->refresh();
    expect($account->index_status)->toBe('failed')
        ->and($account->index_error)->toContain('Conecte a conta novamente')
        ->and($account->index_generation)->toBe(1)
        ->and(DriveEntry::query()->count())->toBe(5)
        ->and(DriveEntry::query()->where('name', 'parcial.txt')->exists())->toBeFalse();
});

test('accounts connected before the search existed are not indexed', function () {
    $account = GoogleAccount::factory()->legacyScope()->create();
    $calls = fakeRclone([]);

    expect($account->canIndex())->toBeFalse()
        ->and(app(DriveIndexer::class)->index($account))->toBeFalse()
        ->and($calls)->toHaveCount(0);
});

test('search finds existing drive files with account and location', function () {
    $account = GoogleAccount::factory()->create(['label' => 'Drive Y', 'email' => 'y@example.com']);
    fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);
    app(DriveIndexer::class)->index($account);

    $this->actingAs($this->user)
        ->get(route('search.index', ['q' => 'prova']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('search/Index')
            ->has('driveResults', 1)
            ->where('driveResults.0.name', 'Prova Final.doc')
            ->where('driveResults.0.account.label', 'Drive Y')
            ->where('driveResults.0.location', ['Escola', '2024'])
            ->where('driveResults.0.open_url', 'https://drive.google.com/file/d/fileProvaFinal01/view?authuser=y%40example.com')
            ->where('driveResults.0.folder_url', 'https://drive.google.com/drive/folders/folder2024000001?authuser=y%40example.com')
        );
});

test('search ignores case, accents and word order', function () {
    $account = GoogleAccount::factory()->create();
    fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);
    app(DriveIndexer::class)->index($account);

    $this->actingAs($this->user)
        ->get(route('search.index', ['q' => 'MATEMATICA avaliacao']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('driveResults', 1)
            ->where('driveResults.0.name', 'Avaliação de matemática.docx')
            ->where('driveResults.0.location', [])
            ->where('driveResults.0.folder_url', 'https://drive.google.com/drive/my-drive')
        );
});

test('search treats wildcard characters literally', function () {
    $account = GoogleAccount::factory()->create();
    fakeRclone(['lsjson' => Process::result(output: sampleDrive())]);
    app(DriveIndexer::class)->index($account);

    $this->actingAs($this->user)
        ->get(route('search.index', ['q' => '%%']))
        ->assertInertia(fn (Assert $page) => $page->has('driveResults', 0));
});

test('search also finds files sent through Drive Central', function () {
    $account = GoogleAccount::factory()->create(['label' => 'Drive X']);
    $parent = Folder::query()->create(['name' => 'Trabalho']);
    $child = Folder::query()->create(['name' => 'Provas', 'parent_id' => $parent->id]);

    StoredFile::factory()->for($account, 'account')->create(['name' => 'prova-1.pdf', 'folder_id' => $child->id, 'status' => FileStatus::Available]);
    StoredFile::factory()->for($account, 'account')->create(['name' => 'prova-velha.pdf', 'trashed_at' => now()]);
    StoredFile::factory()->for($account, 'account')->create(['name' => 'outro.pdf']);

    $this->actingAs($this->user)
        ->get(route('search.index', ['q' => 'Prova']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('systemResults', 1)
            ->where('systemResults.0.name', 'prova-1.pdf')
            ->where('systemResults.0.location', ['Trabalho', 'Provas'])
            ->where('systemResults.0.account.label', 'Drive X')
        );
});

test('a too short query returns nothing', function () {
    $this->actingAs($this->user)
        ->get(route('search.index', ['q' => 'a']))
        ->assertInertia(fn (Assert $page) => $page->has('driveResults', 0)->has('systemResults', 0));
});

test('reindex queues only accounts allowed to list files', function () {
    Queue::fake();
    $ok = GoogleAccount::factory()->create();
    $legacy = GoogleAccount::factory()->legacyScope()->create();

    $this->actingAs($this->user)->post(route('search.reindex'))->assertRedirect();

    Queue::assertPushed(IndexAccountFiles::class, 1);
    Queue::assertPushed(IndexAccountFiles::class, fn ($job) => $job->accountId === $ok->id);

    expect($ok->refresh()->index_status)->toBe('queued')
        ->and($legacy->refresh()->index_status)->toBeNull();
});

test('search requires login', function () {
    $this->get(route('search.index'))->assertRedirect(route('login'));
});
