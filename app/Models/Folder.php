<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pasta virtual (existe apenas no banco; não corresponde a pastas no Drive).
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Folder extends Model
{
    protected $fillable = ['parent_id', 'name'];

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    /**
     * @return HasMany<Folder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Folder::class, 'parent_id');
    }

    /**
     * @return HasMany<StoredFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(StoredFile::class);
    }

    /**
     * Caminho da raiz até esta pasta (inclusive).
     *
     * @return list<Folder>
     */
    public function ancestry(): array
    {
        $chain = [];
        $node = $this;
        $guard = 0;

        while ($node && $guard++ < 100) {
            array_unshift($chain, $node);
            $node = $node->parent;
        }

        return $chain;
    }

    /**
     * IDs desta pasta e de todas as subpastas.
     *
     * @return list<int>
     */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];
        $guard = 0;

        while ($frontier !== [] && $guard++ < 100) {
            $frontier = Folder::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Verdadeiro se $candidate é esta pasta ou uma descendente dela.
     */
    public function containsOrIs(Folder $candidate): bool
    {
        foreach ($candidate->ancestry() as $node) {
            if ($node->id === $this->id) {
                return true;
            }
        }

        return false;
    }
}
