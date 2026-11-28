<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Item (arquivo ou pasta) que já existia em uma conta Google, registrado no
 * índice de busca. Somente metadados; o Drive Central não gerencia esses itens.
 *
 * @property int $id
 * @property int $google_account_id
 * @property int $generation
 * @property string|null $drive_id
 * @property string $name
 * @property string $search_name
 * @property string $path
 * @property bool $is_dir
 * @property int|null $size
 * @property CarbonImmutable|null $modified_at
 * @property-read GoogleAccount $account
 */
class DriveEntry extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public const ID_PATTERN = '/^[A-Za-z0-9_-]{10,200}$/';

    protected function casts(): array
    {
        return [
            'generation' => 'integer',
            'is_dir' => 'boolean',
            'size' => 'integer',
            'modified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<GoogleAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class, 'google_account_id');
    }

    /**
     * Forma normalizada usada na busca: minúsculas e sem acentos.
     */
    public static function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * Pasta que contém o item ('' = raiz do Meu Drive).
     */
    public function parentPath(): string
    {
        $parent = dirname($this->path);

        return $parent === '.' ? '' : $parent;
    }

    /**
     * Link para abrir o item no Google Drive (na conta certa, via authuser).
     */
    public static function driveUrl(?string $driveId, bool $isDir, ?string $email): ?string
    {
        if ($driveId !== null && preg_match(self::ID_PATTERN, $driveId) !== 1) {
            return null;
        }

        $url = match (true) {
            $driveId === null => 'https://drive.google.com/drive/my-drive',
            $isDir => 'https://drive.google.com/drive/folders/'.$driveId,
            default => 'https://drive.google.com/file/d/'.$driveId.'/view',
        };

        return $email ? $url.'?authuser='.rawurlencode($email) : $url;
    }
}
