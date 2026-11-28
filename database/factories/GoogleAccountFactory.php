<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Models\GoogleAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GoogleAccount>
 */
class GoogleAccountFactory extends Factory
{
    private static int $sequence = 0;

    public function definition(): array
    {
        $n = ++self::$sequence;
        $gb = 1024 ** 3;

        return [
            'uuid' => (string) Str::uuid(),
            'remote_name' => sprintf('gdrive%02d', $n % 100),
            'label' => "Conta {$n}",
            'email' => null,
            'client_kind' => 'rclone',
            'drive_scope' => 'drive.file,drive.metadata.readonly',
            'status' => AccountStatus::Connected,
            'quota_total' => 15 * $gb,
            'quota_used' => 5 * $gb,
            'quota_free' => 10 * $gb,
            'quota_trashed' => 0,
            'quota_checked_at' => now(),
        ];
    }

    /**
     * Conta conectada antes da busca existir (só enxerga o que o app criou).
     */
    public function legacyScope(): static
    {
        return $this->state(fn () => ['drive_scope' => 'drive.file']);
    }

    public function free(int $bytes): static
    {
        return $this->state(fn () => ['quota_free' => $bytes]);
    }
}
