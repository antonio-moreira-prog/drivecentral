<?php

namespace App\Models;

use App\Enums\FileStatus;
use Carbon\CarbonImmutable;
use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arquivo gerenciado pelo Drive Central. O Laravel é a fonte de verdade sobre
 * qual conta guarda o arquivo e em qual caminho remoto.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $folder_id
 * @property int|null $google_account_id
 * @property string $name
 * @property string|null $mime_type
 * @property int $size
 * @property int $received_bytes
 * @property string|null $remote_path
 * @property FileStatus $status
 * @property string|null $error
 * @property CarbonImmutable|null $uploaded_at
 * @property CarbonImmutable|null $trashed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read GoogleAccount|null $account
 * @property-read Folder|null $folder
 */
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory;

    protected $fillable = [
        'uuid', 'folder_id', 'google_account_id', 'name', 'mime_type', 'size',
        'received_bytes', 'remote_path', 'status', 'error', 'uploaded_at', 'trashed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => FileStatus::class,
            'size' => 'integer',
            'received_bytes' => 'integer',
            'uploaded_at' => 'datetime',
            'trashed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<GoogleAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class, 'google_account_id');
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @param  Builder<StoredFile>  $query
     */
    public function scopeNotTrashed(Builder $query): void
    {
        $query->whereNull('trashed_at');
    }

    /**
     * Caminho local do arquivo temporário (fora do webroot).
     */
    public function stagingPath(): string
    {
        return rtrim((string) config('drivecentral.uploads.staging_path'), '/\\').DIRECTORY_SEPARATOR.$this->uuid.'.part';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'size' => $this->size,
            'mime_type' => $this->mime_type,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'received_bytes' => $this->received_bytes,
            'error' => $this->error,
            'folder_id' => $this->folder_id,
            'account' => $this->account ? [
                'id' => $this->account->id,
                'label' => $this->account->label,
            ] : null,
            'uploaded_at' => $this->uploaded_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'trashed_at' => $this->trashed_at?->toIso8601String(),
        ];
    }
}
