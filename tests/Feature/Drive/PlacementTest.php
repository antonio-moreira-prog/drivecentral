<?php

use App\Enums\AccountStatus;
use App\Enums\FileStatus;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Services\Storage\NoSpaceAvailableException;
use App\Services\Storage\PlacementService;

beforeEach(function () {
    config(['drivecentral.uploads.account_free_margin' => 0]);
});

test('picks the account with the most available space', function () {
    $small = GoogleAccount::factory()->free(100)->create();
    $large = GoogleAccount::factory()->free(1000)->create();

    $file = app(PlacementService::class)->reserve(['name' => 'a.bin', 'size' => 50]);

    expect($file->google_account_id)->toBe($large->id)
        ->and($file->status)->toBe(FileStatus::Uploading)
        ->and($file->remote_path)->toStartWith('DriveCentral/files/')
        ->and($file->remote_path)->not->toContain('a.bin');
});

test('reservations of in-progress uploads are subtracted', function () {
    $a = GoogleAccount::factory()->free(1000)->create();
    $b = GoogleAccount::factory()->free(700)->create();

    StoredFile::factory()->for($a, 'account')->status(FileStatus::Uploading)->create(['size' => 600]);

    // a: 1000 - 600 = 400 disponível; b: 700 -> b vence.
    $file = app(PlacementService::class)->reserve(['name' => 'x', 'size' => 300]);

    expect($file->google_account_id)->toBe($b->id);
});

test('uploads are distributed across two accounts as space is consumed', function () {
    $a = GoogleAccount::factory()->free(1000)->create();
    $b = GoogleAccount::factory()->free(900)->create();
    $placement = app(PlacementService::class);

    $first = $placement->reserve(['name' => '1', 'size' => 400]);   // a (1000)
    $second = $placement->reserve(['name' => '2', 'size' => 400]);  // b (900 > 600)
    $third = $placement->reserve(['name' => '3', 'size' => 400]);   // a (600 > 500)

    expect([$first->google_account_id, $second->google_account_id, $third->google_account_id])
        ->toBe([$a->id, $b->id, $a->id]);
});

test('never places a file in an account without enough space', function () {
    GoogleAccount::factory()->free(100)->create();
    GoogleAccount::factory()->free(200)->create();

    app(PlacementService::class)->reserve(['name' => 'big', 'size' => 201]);
})->throws(NoSpaceAvailableException::class);

test('accounts with errors or unknown quota are skipped', function () {
    GoogleAccount::factory()->free(10_000)->create(['status' => AccountStatus::Error]);
    GoogleAccount::factory()->create(['quota_free' => null]);
    $ok = GoogleAccount::factory()->free(500)->create();

    $file = app(PlacementService::class)->reserve(['name' => 'x', 'size' => 400]);

    expect($file->google_account_id)->toBe($ok->id);
});

test('safety margin is respected', function () {
    config(['drivecentral.uploads.account_free_margin' => 100]);
    GoogleAccount::factory()->free(500)->create();

    app(PlacementService::class)->reserve(['name' => 'x', 'size' => 450]);
})->throws(NoSpaceAvailableException::class);
