<?php

use App\Enums\OAuthStatus;
use App\Jobs\ConnectGoogleAccount;
use App\Models\GoogleAccount;
use App\Models\OAuthSession;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Accounts\AccountConnector;
use App\Services\Rclone\RcloneRunner;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->user = User::factory()->create();
});

function oauthSession(string $remote = 'gdrive01'): OAuthSession
{
    return OAuthSession::query()->create([
        'remote_name' => $remote,
        'status' => OAuthStatus::Starting,
        'expires_at' => now()->addMinutes(10),
    ]);
}

function configCreateRunning(int $exitCode = 0, string $extraError = '')
{
    return Process::describe()
        ->errorOutput('NOTICE: Make sure your Redirect URL is set to "http://127.0.0.1:53682/" in your custom config.')
        ->errorOutput('NOTICE: Please go to the following link: http://127.0.0.1:53682/auth?state=Abc_123-xyz')
        ->errorOutput('NOTICE: Log in and authorize rclone for access')
        ->errorOutput($extraError ?: 'NOTICE: Waiting for code...')
        ->runsFor(iterations: 3)
        ->exitCode($exitCode);
}

test('starting a connection creates a session on the oauth queue', function () {
    Queue::fake();
    fakeRclone(['listremotes' => Process::result(output: "gdrive01:\n")]);
    GoogleAccount::factory()->create(['remote_name' => 'gdrive02']);

    $this->actingAs($this->user)
        ->postJson(route('accounts.connect'), ['label' => 'Pessoal'])
        ->assertCreated()
        ->assertJson(['status' => 'starting']);

    $session = OAuthSession::query()->sole();
    expect($session->remote_name)->toBe('gdrive03');

    Queue::assertPushedOn('oauth', ConnectGoogleAccount::class);
});

test('only one connection may run at a time', function () {
    Queue::fake();
    fakeRclone(['listremotes' => Process::result()]);
    oauthSession();

    $this->actingAs($this->user)
        ->postJson(route('accounts.connect'))
        ->assertStatus(409);
});

test('the rclone oauth flow connects an account and reads its quota', function () {
    $session = oauthSession();

    $calls = fakeRclone([
        'config create' => configCreateRunning(),
        'about' => Process::result(output: aboutJson(16_106_127_360, 1_073_741_824, 15_032_385_536)),
        'lsf' => Process::result(errorOutput: 'directory not found', exitCode: 3),
        'config userinfo' => Process::result(errorOutput: 'doesn\'t support UserInfo', exitCode: 1),
        'touch' => Process::result(),
    ]);

    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));

    $session->refresh();
    expect($session->status)->toBe(OAuthStatus::Completed);

    $account = GoogleAccount::query()->sole();
    expect($account->remote_name)->toBe('gdrive01')
        ->and($account->quota_free)->toBe(15_032_385_536)
        ->and($account->quota_total)->toBe(16_106_127_360);

    $create = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'config create');
    expect($create)->toContain('scope=drive.file,drive.metadata.readonly')
        ->not->toContain('--auth-no-open-browser') // flag só existe em `rclone authorize`
        ->toContain('--no-output');

    // Permissão registrada e índice de busca montado logo após conectar.
    expect($account->drive_scope)->toBe('drive.file,drive.metadata.readonly')
        ->and($account->canIndex())->toBeTrue()
        ->and(collect($calls)->contains(fn ($c) => in_array('-R', $c, true)))->toBeTrue();

    // Marcador de identidade gravado na conta.
    $touch = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'touch');
    expect(end($touch))->toBe('gdrive01:DriveCentral/.drivecentral/contas/'.$account->uuid);
});

test('the auth url is exposed only while waiting for the user', function () {
    $session = oauthSession();
    $session->forceFill(['status' => OAuthStatus::WaitingUser, 'auth_url' => 'http://127.0.0.1:53682/auth?state=abc'])->save();

    $this->actingAs($this->user)
        ->getJson(route('accounts.connect.status', $session))
        ->assertJson(['status' => 'waiting_user', 'auth_url' => 'http://127.0.0.1:53682/auth?state=abc']);

    $session->forceFill(['status' => OAuthStatus::Completed])->save();

    $this->getJson(route('accounts.connect.status', $session))->assertJson(['auth_url' => null]);
});

test('a revoked or denied authorization fails clearly and cleans the remote', function () {
    $session = oauthSession();

    $calls = fakeRclone([
        'config create' => configCreateRunning(1, 'CRITICAL: Failed to create file system: failed to get token: oauth2: "access_denied"'),
        'config delete' => Process::result(),
    ]);

    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));

    expect($session->refresh()->status)->toBe(OAuthStatus::Failed)
        ->and($session->error)->toContain('negada')
        ->and(GoogleAccount::query()->count())->toBe(0)
        ->and(collect($calls)->contains(fn ($c) => rcloneSubcommand($c) === 'config delete'))->toBeTrue();
});

test('connecting the same Google account twice is refused', function () {
    $existing = GoogleAccount::factory()->create(['remote_name' => 'gdrive01', 'label' => 'Trabalho']);
    $session = oauthSession('gdrive02');

    fakeRclone([
        'config create' => configCreateRunning(),
        'about' => Process::result(output: aboutJson(100, 1, 99)),
        'lsf' => Process::result(output: $existing->uuid."\n"),
        'config delete' => Process::result(),
    ]);

    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));

    expect($session->refresh()->status)->toBe(OAuthStatus::Failed)
        ->and($session->error)->toContain('Trabalho')
        ->and(GoogleAccount::query()->count())->toBe(1);
});

test('a cancelled session stops rclone', function () {
    $session = oauthSession();

    fakeRclone([
        'config create' => Process::describe()->errorOutput('NOTICE: http://127.0.0.1:53682/auth?state=x')->runsFor(iterations: 50),
        'config delete' => Process::result(),
    ]);

    $session->forceFill(['status' => OAuthStatus::Cancelled])->save();
    // A sessão cancelada nem inicia o processo.
    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));

    expect($session->refresh()->status)->toBe(OAuthStatus::Cancelled)
        ->and(GoogleAccount::query()->count())->toBe(0);
});

test('custom oauth client is passed to rclone and stored encrypted', function () {
    $this->actingAs($this->user)->put(route('accounts.client'), [
        'client_id' => '123-abc.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-segredo_teste',
    ])->assertSessionHasNoErrors();

    $raw = DB::table('settings')->where('key', AccountConnector::CLIENT_SECRET_KEY)->value('value');
    expect($raw)->not->toContain('GOCSPX')
        ->and(Setting::get(AccountConnector::CLIENT_SECRET_KEY))->toBe('GOCSPX-segredo_teste');

    $session = oauthSession();
    $calls = fakeRclone([
        'config create' => configCreateRunning(),
        'about' => Process::result(output: aboutJson(100, 1, 99)),
        'lsf' => Process::result(),
        'touch' => Process::result(),
    ]);

    (new ConnectGoogleAccount($session->id))->handle(app(RcloneRunner::class), app(AccountConnector::class));

    $create = collect($calls)->first(fn ($c) => rcloneSubcommand($c) === 'config create');
    expect($create)->toContain('client_id=123-abc.apps.googleusercontent.com')
        ->and(GoogleAccount::query()->sole()->client_kind)->toBe('custom');
});

test('an account holding files cannot be disconnected', function () {
    $account = GoogleAccount::factory()->create();
    StoredFile::factory()->for($account, 'account')->create();
    fakeRclone([]);

    $this->actingAs($this->user)->delete(route('accounts.destroy', $account))->assertRedirect();

    expect(GoogleAccount::query()->count())->toBe(1);
    Process::assertNothingRan();
});

test('an empty account can be disconnected', function () {
    $account = GoogleAccount::factory()->create(['remote_name' => 'gdrive07']);
    $calls = fakeRclone(['config delete' => Process::result()]);

    $this->actingAs($this->user)->delete(route('accounts.destroy', $account))->assertRedirect();

    expect(GoogleAccount::query()->count())->toBe(0)
        ->and(end($calls[0]))->toBe('gdrive07');
});

test('quota refresh marks an account with revoked token as error', function () {
    $account = GoogleAccount::factory()->create();
    fakeRclone([
        'about' => Process::result(errorOutput: 'Failed to about: couldn\'t fetch token: invalid_grant: Token has been expired or revoked.', exitCode: 1),
    ]);

    $this->actingAs($this->user)->post(route('accounts.refresh', $account))->assertRedirect();

    $account->refresh();
    expect($account->status->value)->toBe('error')
        ->and($account->last_error)->toContain('revogada');
});
