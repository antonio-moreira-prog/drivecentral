<?php

use App\Enums\AccountStatus;
use App\Enums\OAuthStatus;
use App\Jobs\ConnectGoogleAccount;
use App\Models\GoogleAccount;
use App\Models\OAuthSession;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Accounts\AccountConnector;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\QuotaService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->user = User::factory()->create();
    $this->conf = storage_path('framework/testing/rclone-'.bin2hex(random_bytes(4)).'.conf');
    File::ensureDirectoryExists(dirname($this->conf));
    File::put($this->conf, "CONFIG-ORIGINAL\n");
    config(['drivecentral.rclone.config' => $this->conf]);
});

afterEach(function () {
    File::delete([$this->conf, $this->conf.'.reconnect.bak']);
});

function reconnectSession(GoogleAccount $account): OAuthSession
{
    return OAuthSession::query()->create([
        'remote_name' => $account->remote_name,
        'target_account_id' => $account->id,
        'status' => OAuthStatus::Starting,
        'expires_at' => now()->addMinutes(10),
    ]);
}

function runConnectJob(OAuthSession $session): void
{
    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));
}

function rcloneWaitingForCode(int $exitCode = 0, ?Closure $whileRunning = null)
{
    return function () use ($exitCode, $whileRunning) {
        $whileRunning?->__invoke();

        return Process::describe()
            ->errorOutput('NOTICE: go to the following link: http://127.0.0.1:53682/auth?state=Rec_123-abc')
            ->runsFor(iterations: 2)
            ->exitCode($exitCode);
    };
}

test('reconnect endpoint starts a session for the same remote', function () {
    Queue::fake();
    $account = GoogleAccount::factory()->create(['remote_name' => 'gdrive04', 'status' => AccountStatus::Error]);

    $this->actingAs($this->user)
        ->postJson(route('accounts.reconnect', $account))
        ->assertCreated()
        ->assertJson(['reconnect' => true]);

    $session = OAuthSession::query()->sole();
    expect($session->remote_name)->toBe('gdrive04')
        ->and($session->target_account_id)->toBe($account->id);
});

test('reconnecting the same Google account renews the token and keeps the remote', function () {
    $account = GoogleAccount::factory()->legacyScope()->create(['remote_name' => 'gdrive03', 'status' => AccountStatus::Error, 'last_error' => 'revogada']);
    $session = reconnectSession($account);

    $calls = fakeRclone([
        // Simula o Rclone gravando o token novo no arquivo.
        'config update' => rcloneWaitingForCode(0, fn () => File::put(config('drivecentral.rclone.config'), "CONFIG-NOVO\n")),
        'about' => Process::result(output: aboutJson(1000, 100, 900)),
        'lsf' => Process::result(output: $account->uuid."\n"),
    ]);

    runConnectJob($session);

    expect($session->refresh()->status)->toBe(OAuthStatus::Completed)
        ->and($account->refresh()->status)->toBe(AccountStatus::Connected)
        ->and($account->last_error)->toBeNull()
        ->and($account->quota_free)->toBe(900)
        ->and(File::get($this->conf))->toBe("CONFIG-NOVO\n")
        ->and(file_exists($this->conf.'.reconnect.bak'))->toBeFalse();

    $update = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'config update');
    expect($update)->toContain('gdrive03')->toContain('config_refresh_token=true')
        // Conta antiga (só drive.file) ganha a permissão de listar para a busca.
        ->toContain('scope=drive.file,drive.metadata.readonly')
        ->and(collect($calls)->contains(fn ($c) => rcloneSubcommand($c) === 'config delete'))->toBeFalse()
        ->and($account->drive_scope)->toBe('drive.file,drive.metadata.readonly');
});

test('authorizing a different Google account during reconnect restores the previous config', function () {
    $account = GoogleAccount::factory()->create(['remote_name' => 'gdrive02', 'status' => AccountStatus::Error, 'label' => 'Pessoal']);
    StoredFile::factory()->for($account, 'account')->create(['size' => 10]);
    $session = reconnectSession($account);

    fakeRclone([
        'config update' => rcloneWaitingForCode(0, fn () => File::put(config('drivecentral.rclone.config'), "CONFIG-DE-OUTRA-CONTA\n")),
        'about' => Process::result(output: aboutJson(1000, 1, 999)),
        'lsf' => Process::result(output: ''),                       // sem marcador
        'lsjson' => Process::result(errorOutput: 'object not found', exitCode: 3), // arquivo não existe lá
    ]);

    runConnectJob($session);

    expect($session->refresh()->status)->toBe(OAuthStatus::Failed)
        ->and($session->error)->toContain('Pessoal')
        ->and(File::get($this->conf))->toBe("CONFIG-ORIGINAL\n")
        ->and($account->refresh()->status)->toBe(AccountStatus::Error);
});

test('a failed or cancelled reconnect never deletes the existing remote', function () {
    $account = GoogleAccount::factory()->create(['remote_name' => 'gdrive05']);
    $session = reconnectSession($account);

    $calls = fakeRclone([
        'config update' => rcloneWaitingForCode(1, fn () => File::put(config('drivecentral.rclone.config'), "PARCIAL\n")),
    ]);

    runConnectJob($session);

    expect($session->refresh()->status)->toBe(OAuthStatus::Failed)
        ->and(File::get($this->conf))->toBe("CONFIG-ORIGINAL\n")
        ->and(collect($calls)->contains(fn ($c) => rcloneSubcommand($c) === 'config delete'))->toBeFalse();
});

test('quota refresh flags an account whose token now belongs to another Google account', function () {
    $account = GoogleAccount::factory()->create();
    StoredFile::factory()->for($account, 'account')->create();

    fakeRclone([
        'about' => Process::result(output: aboutJson(1000, 1, 999)),
        'lsf' => Process::result(output: "outra-conta-uuid\n"),
        'lsjson' => Process::result(errorOutput: 'object not found', exitCode: 3),
    ]);

    expect(app(QuotaService::class)->refresh($account))->toBeFalse()
        ->and($account->refresh()->status)->toBe(AccountStatus::Error)
        ->and($account->last_error)->toContain('Reconectar');
});

test('a missing marker is recreated when a known file proves the identity', function () {
    $account = GoogleAccount::factory()->create();
    $file = StoredFile::factory()->for($account, 'account')->create(['size' => 4321]);

    $calls = fakeRclone([
        'about' => Process::result(output: aboutJson(1000, 1, 999)),
        'lsf' => Process::result(output: ''),
        'lsjson' => Process::result(output: json_encode(['Size' => 4321])),
        'touch' => Process::result(),
    ]);

    expect(app(QuotaService::class)->refresh($account))->toBeTrue()
        ->and($account->refresh()->status)->toBe(AccountStatus::Connected);

    $touch = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'touch');
    expect(end($touch))->toBe($account->remote_name.':DriveCentral/.drivecentral/contas/'.$account->uuid);
});
