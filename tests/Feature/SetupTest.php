<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('every page redirects to setup while no admin exists', function () {
    $this->get('/')->assertRedirect(route('setup'));
    $this->get(route('files.index'))->assertRedirect(route('setup'));
});

test('setup page is shown on first access', function () {
    $this->get(route('setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Setup'));
});

test('setup creates the admin and logs in', function () {
    $response = $this->post(route('setup.store'), [
        'name' => 'Admin',
        'email' => 'Admin@Example.com',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
    ]);

    $response->assertRedirect(route('accounts.index'));
    $this->assertAuthenticated();

    $user = User::query()->sole();
    expect($user->email)->toBe('admin@example.com')
        ->and($user->password)->not->toBe('senha-forte-123');
});

test('setup rejects weak passwords', function () {
    $this->post(route('setup.store'), [
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => 'curta',
        'password_confirmation' => 'curta',
    ])->assertSessionHasErrors('password');

    expect(User::query()->count())->toBe(0);
});

test('setup is closed once an admin exists (no public registration)', function () {
    User::factory()->create();

    $this->get(route('setup'))->assertRedirect(route('login'));

    $this->post(route('setup.store'), [
        'name' => 'Intruso',
        'email' => 'intruso@example.com',
        'password' => 'senha-forte-123',
        'password_confirmation' => 'senha-forte-123',
    ])->assertRedirect(route('login'));

    expect(User::query()->count())->toBe(1);
});

test('public registration route does not exist', function () {
    User::factory()->create();

    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

test('health endpoint reports readiness without authentication', function () {
    config(['drivecentral.uploads.staging_path' => storage_path('framework/testing/staging')]);
    config(['drivecentral.rclone.config' => storage_path('framework/testing/rclone/rclone.conf')]);
    @mkdir(storage_path('framework/testing/rclone'), 0777, true);

    $this->getJson(route('health.ready'))
        ->assertOk()
        ->assertJson(['status' => 'ok']);
});

test('security headers are present', function () {
    $this->get(route('setup'))
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});
