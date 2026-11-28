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
 * @property string $drive_scope
 * @property AccountStatus $status
 * @property int|null $quota_total
 * @property int|null $quota_used
 * @property int|null $quota_free
 * @property int|null $quota_trashed
 * @property CarbonImmutable|null $quota_checked_at
 * @property string|null $last_error
 * @property string|null $index_status
 * @property int $index_generation
 * @property int|null $indexed_count
 * @property CarbonImmutable|null $indexed_at
 * @property CarbonImmutable|null $index_started_at
 * @property string|null $index_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GoogleAccount extends Model
{
    /** @use HasFactory<GoogleAccountFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid', 'remote_name', 'label', 'email', 'client_kind', 'drive_scope', 'status',
        'quota_total', 'quota_used', 'quota_free', 'quota_trashed',
        'quota_checked_at', 'last_error',
    ];

    protected $attributes = [
        'drive_scope' => 'drive.file',
        'index_generation' => 0,
    ];

    /**
     * Escopos que permitem listar os arquivos que já estavam na conta.
     */
    public const LISTING_SCOPES = ['drive', 'drive.readonly', 'drive.metadata.readonly', 'drive.metadata'];

    protected function casts(): array
    {
        return [
            'status' => AccountStatus::class,
            'quota_total' => 'integer',
            'quota_used' => 'integer',
            'quota_free' => 'integer',
            'quota_trashed' => 'integer',
            'quota_checked_at' => 'datetime',
            'index_generation' => 'integer',
            'indexed_count' => 'integer',
            'indexed_at' => 'datetime',
            'index_started_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StoredFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(StoredFile::class);
    }

    /**
     * @return HasMany<DriveEntry, $this>
     */
    public function driveEntries(): HasMany
    {
        return $this->hasMany(DriveEntry::class);
    }

    /**
     * Verdadeiro se a autorização desta conta permite indexar os arquivos
     * que já existiam no Google Drive (contas antigas precisam reconectar).
     */
    public function canIndex(): bool
    {
        $scopes = array_map('trim', explode(',', (string) $this->drive_scope));

        return array_intersect($scopes, self::LISTING_SCOPES) !== [];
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
