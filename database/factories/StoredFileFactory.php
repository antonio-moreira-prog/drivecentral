<?php

namespace Database\Factories;

use App\Enums\FileStatus;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use App\Services\Storage\RemotePaths;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'google_account_id' => GoogleAccount::factory(),
            'name' => fake()->word().'.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'received_bytes' => 1024,
            'remote_path' => RemotePaths::forFile($uuid),
            'status' => FileStatus::Available,
            'uploaded_at' => now(),
        ];
    }

    public function status(FileStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
