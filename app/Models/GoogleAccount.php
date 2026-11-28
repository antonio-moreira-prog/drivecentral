<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\FileStatus;
use App\Services\Rclone\Quota;
use Carbon\CarbonImmutable;
use Database\Factories\GoogleAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma conta Google conectada = um remote Rclone independente.
 *
 * @property int $id
 * @property string $uuid
 * @property string $remote_name
 * @property string $label
 * @property string|null $email
 * @property string $client_kind
 * @property AccountStatus $status
 * @property int|null $quota_total
 * @property int|null $quota_used
 * @property int|null $quota_free
 * @property int|null $quota_trashed
 * @property CarbonImmutable|null $quota_checked_at
 * @property string|null $last_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GoogleAccount extends Model
{
    /** @use HasFactory<GoogleAccountFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid', 'remote_name', 'label', 'email', 'client_kind', 'status',
        'quota_total', 'quota_used', 'quota_free', 'quota_trashed',
        'quota_checked_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'status' => AccountStatus::class,
            'quota_total' => 'integer',
            'quota_used' => 'integer',
            'quota_free' => 'integer',
            'quota_trashed' => 'integer',
            'quota_checked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StoredFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(StoredFile::class);
    }

    public function applyQuota(Quota $quota): void
    {
        $this->forceFill([
            'quota_total' => $quota->total,
            'quota_used' => $quota->used,
            'quota_free' => $quota->free,
            'quota_trashed' => $quota->trashed,
            'quota_checked_at' => now(),
            'status' => AccountStatus::Connected,
            'last_error' => null,
        ])->save();
    }

    /**
     * Bytes reservados por uploads ainda não concluídos nesta conta.
     */
    public function reservedBytes(): int
    {
        return (int) $this->files()
            ->whereIn('status', FileStatus::reserving())
            ->sum('size');
    }

    /**
     * Bytes armazenados pelo Drive Central nesta conta.
     */
    public function storedBytes(): int
    {
        return (int) $this->files()
            ->whereIn('status', [FileStatus::Available->value, FileStatus::Deleting->value])
            ->sum('size');
    }
}
