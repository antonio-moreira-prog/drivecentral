<?php

use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    User::factory()->create();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('dashboard aggregates the space of all accounts', function () {
    $gb = 1024 ** 3;
    $user = User::factory()->create();

    $a = GoogleAccount::factory()->create(['quota_total' => 15 * $gb, 'quota_used' => 5 * $gb, 'quota_free' => 10 * $gb]);
    GoogleAccount::factory()->create(['quota_total' => 15 * $gb, 'quota_used' => 14 * $gb, 'quota_free' => 1 * $gb]);
    StoredFile::factory()->for($a, 'account')->create(['size' => 2048]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('summary.total', 30 * $gb)
            ->where('summary.used', 19 * $gb)
            ->where('summary.free', 11 * $gb)
            ->where('summary.stored', 2048)
            ->where('summary.accounts', 2)
            ->where('summary.files', 1)
            ->has('accounts', 2),
        );
});
