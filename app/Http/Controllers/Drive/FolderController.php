<?php

namespace App\Http\Controllers\Drive;

use App\Enums\FileStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SyncRemotePath;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Support\DisplayName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Pastas virtuais: existem só no banco. Mover/renomear não toca no Google.
 */
class FolderController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:1000', DisplayName::rule()],
            'parent_id' => ['nullable', 'integer', 'exists:folders,id'],
        ]);

        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        Folder::query()->create([
            'parent_id' => $parentId,
            'name' => DisplayName::uniqueFolderName($parentId, DisplayName::normalize($data['name'])),
        ]);

        return back();
    }

    public function update(Request $request, Folder $folder): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:1000', DisplayName::rule()],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:folders,id'],
        ]);

        $parentId = array_key_exists('parent_id', $data) ? ($data['parent_id'] !== null ? (int) $data['parent_id'] : null) : $folder->parent_id;

        if ($parentId !== null && $folder->containsOrIs(Folder::query()->findOrFail($parentId))) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Não é possível mover uma pasta para dentro dela mesma.']);

            return back();
        }

        $name = isset($data['name']) ? DisplayName::normalize($data['name']) : $folder->name;

        $folder->forceFill([
            'parent_id' => $parentId,
            'name' => DisplayName::uniqueFolderName($parentId, $name, $folder->id),
        ])->save();

        // Todos os arquivos desta pasta (e subpastas) mudam de caminho no Google.
        StoredFile::query()
            ->whereIn('folder_id', $folder->descendantIds())
            ->whereNull('trashed_at')
            ->where('status', FileStatus::Available)
            ->pluck('id')
            ->each(fn (int $id) => SyncRemotePath::dispatch($id));

        return back();
    }

    public function destroy(Folder $folder): RedirectResponse
    {
        if ($folder->children()->exists() || $folder->files()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'A pasta não está vazia. Mova ou exclua o conteúdo (inclusive itens na lixeira) primeiro.',
            ]);

            return back();
        }

        $parentId = $folder->parent_id;
        $folder->delete();

        return $parentId
            ? redirect()->route('files.folder', $parentId)
            : redirect()->route('files.index');
    }
}
