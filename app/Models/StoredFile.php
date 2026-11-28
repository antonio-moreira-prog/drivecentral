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
 * @property string|null $drive_file_id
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
        'received_bytes', 'remote_path', 'drive_file_id', 'status', 'error', 'uploaded_at', 'trashed_at',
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
     * Tipos que podem ser exibidos DENTRO do app com segurança. Nunca inclui
     * HTML, SVG ou outros formatos que executam código no navegador; o resto
     * abre no visualizador do próprio Google Drive.
     *
     * @var array<string, array{0: string, 1: string}> extensão => [tipo, Content-Type]
     */
    public const PREVIEWABLE = [
        'jpg' => ['image', 'image/jpeg'],
        'jpeg' => ['image', 'image/jpeg'],
        'png' => ['image', 'image/png'],
        'gif' => ['image', 'image/gif'],
        'webp' => ['image', 'image/webp'],
        'avif' => ['image', 'image/avif'],
        'bmp' => ['image', 'image/bmp'],
        'pdf' => ['pdf', 'application/pdf'],
        'mp4' => ['video', 'video/mp4'],
        'webm' => ['video', 'video/webm'],
        'm4v' => ['video', 'video/mp4'],
        'mp3' => ['audio', 'audio/mpeg'],
        'wav' => ['audio', 'audio/wav'],
        'ogg' => ['audio', 'audio/ogg'],
        'm4a' => ['audio', 'audio/mp4'],
        'txt' => ['text', 'text/plain; charset=utf-8'],
        'csv' => ['text', 'text/plain; charset=utf-8'],
        'log' => ['text', 'text/plain; charset=utf-8'],
        'md' => ['text', 'text/plain; charset=utf-8'],
        'json' => ['text', 'text/plain; charset=utf-8'],
    ];

    public function extension(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }

    /**
     * 'image' | 'pdf' | 'video' | 'audio' | 'text' | null (abrir no Google).
     */
    public function previewKind(): ?string
    {
        return self::PREVIEWABLE[$this->extension()][0] ?? null;
    }

    public function previewContentType(): ?string
    {
        return self::PREVIEWABLE[$this->extension()][1] ?? null;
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
            'preview' => $this->status === FileStatus::Available ? $this->previewKind() : null,
            'in_drive' => $this->status === FileStatus::Available,
            // Onde encontrar o arquivo pelo próprio Google Drive.
            'drive_location' => $this->status === FileStatus::Available && $this->trashed_at === null ? $this->remote_path : null,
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
