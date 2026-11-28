<?php

namespace App\Services\Search;

use App\Enums\FileStatus;
use App\Models\DriveEntry;
use App\Models\Folder;
use App\Models\GoogleAccount;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Busca por nome em dois lugares:
 *  - arquivos enviados pelo Drive Central (tabela stored_files);
 *  - arquivos que já existiam nas contas Google (índice drive_entries).
 */
class FileSearch
{
    public const MIN_LENGTH = 2;

    /**
     * @return list<string>
     */
    public static function terms(string $query, bool $normalize): array
    {
        $query = $normalize ? DriveEntry::normalize($query) : mb_strtolower($query);
        $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, 6);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function drive(string $query): array
    {
        $terms = self::terms($query, normalize: true);

        if ($terms === []) {
            return [];
        }

        $entries = DriveEntry::query()
            ->select('drive_entries.*')
            ->join('google_accounts', 'google_accounts.id', '=', 'drive_entries.google_account_id')
            ->whereColumn('drive_entries.generation', 'google_accounts.index_generation')
            ->tap(fn (Builder $q) => $this->whereContainsAll($q, "drive_entries.search_name LIKE ? ESCAPE '!'", $terms))
            ->orderByDesc('drive_entries.is_dir')
            ->orderBy('drive_entries.name')
            ->limit((int) config('drivecentral.search.max_results'))
            ->with('account')
            ->get();

        $parents = $this->parentFolders($entries);

        return array_values($entries->map(function (DriveEntry $entry) use ($parents) {
            $parentPath = $entry->parentPath();
            $email = $entry->account->email;

            return [
                'id' => $entry->id,
                'name' => $entry->name,
                'is_dir' => $entry->is_dir,
                'size' => $entry->size,
                'modified_at' => $entry->modified_at?->toIso8601String(),
                'path' => $entry->path,
                'location' => $parentPath === '' ? [] : explode('/', $parentPath),
                'account' => [
                    'id' => $entry->account->id,
                    'label' => $entry->account->label,
                    'email' => $email,
                ],
                'open_url' => DriveEntry::driveUrl($entry->drive_id, $entry->is_dir, $email),
                // Pasta onde o item está (raiz = "Meu Drive").
                'folder_url' => $parentPath === ''
                    ? DriveEntry::driveUrl(null, true, $email)
                    : (isset($parents[$entry->google_account_id."\0".$parentPath])
                        ? DriveEntry::driveUrl($parents[$entry->google_account_id."\0".$parentPath], true, $email)
                        : null),
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function system(string $query): array
    {
        $terms = self::terms($query, normalize: false);

        if ($terms === []) {
            return [];
        }

        $files = StoredFile::query()
            ->with(['account', 'folder'])
            ->notTrashed()
            ->where('status', '!=', FileStatus::Deleting)
            ->tap(fn (Builder $q) => $this->whereContainsAll($q, "LOWER(name) LIKE ? ESCAPE '!'", $terms))
            ->orderBy('name')
            ->limit((int) config('drivecentral.search.max_results'))
            ->get();

        return array_values($files->map(function (StoredFile $file) {
            $chain = $file->folder ? $file->folder->ancestry() : [];

            return [
                ...$file->toPublicArray(),
                'location' => array_map(fn (Folder $f) => $f->name, $chain),
                'folder_id' => $file->folder_id,
                'account' => $file->account ? [
                    'id' => $file->account->id,
                    'label' => $file->account->label,
                    'email' => $file->account->email,
                ] : null,
            ];
        })->all());
    }

    /**
     * Situação do índice de cada conta (exibida na página de busca).
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(): array
    {
        return array_values(GoogleAccount::query()->orderBy('id')->get()->map(fn (GoogleAccount $a) => [
            'id' => $a->id,
            'label' => $a->label,
            'email' => $a->email,
            'can_index' => $a->canIndex(),
            'index_status' => $a->index_status,
            'indexed_count' => $a->indexed_count,
            'indexed_at' => $a->indexed_at?->toIso8601String(),
            'index_error' => $a->index_error,
        ])->all());
    }

    /**
     * IDs do Google das pastas que contêm os resultados (para "Abrir pasta").
     *
     * @param  Collection<int, DriveEntry>  $entries
     * @return array<string, string>
     */
    private function parentFolders(Collection $entries): array
    {
        $wanted = $entries
            ->map(fn (DriveEntry $e) => ['account' => $e->google_account_id, 'path' => $e->parentPath(), 'generation' => $e->generation])
            ->filter(fn (array $p) => $p['path'] !== '')
            ->unique(fn (array $p) => $p['account']."\0".$p['path']);

        $found = [];

        foreach ($wanted->groupBy('account') as $accountId => $group) {
            DriveEntry::query()
                ->where('google_account_id', $accountId)
                ->where('generation', $group->first()['generation'])
                ->where('is_dir', true)
                ->whereNotNull('drive_id')
                ->whereIn('path', $group->pluck('path')->all())
                ->get(['path', 'drive_id'])
                ->each(function (DriveEntry $dir) use ($accountId, &$found) {
                    $found[$accountId."\0".$dir->path] = (string) $dir->drive_id;
                });
        }

        return $found;
    }

    /**
     * Todas as palavras precisam aparecer no nome (em qualquer ordem). O SQL
     * é fixo no código; só os termos (escapados) entram como parâmetros.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  literal-string  $condition  ex.: "coluna LIKE ? ESCAPE '!'"
     * @param  list<string>  $terms
     */
    private function whereContainsAll(Builder $query, string $condition, array $terms): void
    {
        foreach ($terms as $term) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
            $query->whereRaw($condition, ['%'.$escaped.'%']);
        }
    }
}
