<?php

namespace App\Http\Controllers\Drive;

use App\Enums\FileStatus;
use App\Http\Controllers\Controller;
use App\Jobs\DeleteRemoteFile;
use App\Jobs\SyncRemotePath;
use App\Jobs\TransferFileToDrive;
use App\Models\DriveEntry;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Services\Rclone\RcloneRunner;
use App\Services\Storage\NoSpaceAvailableException;
use App\Services\Storage\PlacementService;
use App\Support\DisplayName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    public function index(?Folder $folder = null): Response
    {
        $folderId = $folder?->id;

        return Inertia::render('files/Index', [
            'folder' => $folder ? ['id' => $folder->id, 'name' => $folder->name, 'parent_id' => $folder->parent_id] : null,
            'breadcrumbs' => $folder
                ? array_map(fn (Folder $f) => ['id' => $f->id, 'name' => $f->name], $folder->ancestry())
                : [],
            'folders' => Folder::query()
                ->where('parent_id', $folderId)
                ->orderBy('name')
                ->withCount(['children', 'files' => fn ($q) => $q->whereNull('trashed_at')])
                ->get()
                ->map(fn (Folder $f) => [
                    'id' => $f->id,
                    'name' => $f->name,
                    'items' => $f->children_count + $f->files_count,
                    'created_at' => $f->created_at?->toIso8601String(),
                ])->all(),
            'files' => StoredFile::query()
                ->with('account')
                ->where('folder_id', $folderId)
                ->notTrashed()
                ->where('status', '!=', FileStatus::Deleting)
                ->orderBy('name')
                ->get()
                ->map(fn (StoredFile $f) => $f->toPublicArray())
                ->all(),
            'allFolders' => $this->folderOptions(),
        ]);
    }

    /**
     * Statuses atualizados (polling do gerenciador durante envios).
     */
    public function statuses(Request $request): JsonResponse
    {
        $ids = array_slice(array_filter((array) $request->query('ids', []), fn ($id) => is_string($id) && Str::isUuid($id)), 0, 200);

        return response()->json([
            'files' => StoredFile::query()->with('account')->whereIn('uuid', $ids)->get()
                ->map(fn (StoredFile $f) => $f->toPublicArray())->all(),
        ]);
    }

    public function download(StoredFile $file, RcloneRunner $rclone): StreamedResponse|RedirectResponse
    {
        $file->loadMissing('account');

        if ($file->status !== FileStatus::Available || ! $file->account || ! $file->remote_path) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este arquivo ainda não está disponível para download.']);

            return back();
        }

        $remote = $file->account->remote_name;
        $path = $file->remote_path;

        $fallback = Str::ascii($file->name);
        $fallback = preg_replace('/[^A-Za-z0-9._ ()-]/', '_', $fallback) ?: 'arquivo';

        // output_buffering fica desligado no php.ini do container, então cada
        // pedaço vai direto ao navegador (memória constante para arquivos grandes).
        return response()->stream(function () use ($rclone, $remote, $path) {
            $rclone->stream($remote, $path, function (string $chunk) {
                echo $chunk;
                flush();
            });
        }, 200, [
            // Sempre como download binário: nunca renderizar conteúdo do usuário.
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $file->size,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'X-Accel-Buffering' => 'no',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Exibe o arquivo dentro do app (imagens, PDF, vídeo, áudio, texto).
     *
     * Segurança: só tipos da lista PREVIEWABLE, Content-Type fixo pelo
     * servidor (nunca o informado no envio), nosniff e, exceto no PDF, CSP
     * "sandbox" (o conteúdo não executa scripts nem acessa o app). Aceita
     * Range para o vídeo/áudio poder avançar e voltar.
     */
    public function preview(Request $request, StoredFile $file, RcloneRunner $rclone): StreamedResponse|\Illuminate\Http\Response
    {
        $file->loadMissing('account');
        $type = $file->previewContentType();

        abort_if($file->status !== FileStatus::Available || ! $file->account || ! $file->remote_path, 404);
        abort_if($type === null, 415, 'Este tipo de arquivo abre no Google Drive.');

        $size = $file->size;
        $start = 0;
        $end = max(0, $size - 1);
        $status = 200;

        if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', (string) $request->header('Range'), $m) === 1 && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);       // últimos N bytes
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            }

            if ($start > $end || $start >= $size) {
                return response('', 416, ['Content-Range' => "bytes */{$size}"]);
            }

            $status = 206;
        }

        $length = $size === 0 ? 0 : $end - $start + 1;
        $remote = $file->account->remote_name;
        $path = $file->remote_path;

        $fallback = preg_replace('/[^A-Za-z0-9._ ()-]/', '_', Str::ascii($file->name)) ?: 'arquivo';

        $headers = [
            'Content-Type' => $type,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $file->name, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store',
            'X-Accel-Buffering' => 'no',
            'Content-Security-Policy' => $file->previewKind() === 'pdf'
                ? "frame-ancestors 'self'"
                : "sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'",
        ];

        if ($status === 206) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }

        return response()->stream(function () use ($rclone, $remote, $path, $start, $length, $status) {
            if ($length === 0) {
                return;
            }

            $rclone->stream($remote, $path, function (string $chunk) {
                echo $chunk;
                flush();
            }, $status === 206 ? $start : null, $status === 206 ? $length : null);
        }, $status, $headers);
    }

    /**
     * Abre o arquivo no visualizador do Google Drive (na conta certa).
     */
    public function openInDrive(StoredFile $file, RcloneRunner $rclone): RedirectResponse
    {
        $file->loadMissing('account');
        abort_if($file->status !== FileStatus::Available || ! $file->account || ! $file->remote_path, 404);

        if ($file->drive_file_id === null) {
            $id = $rclone->stat($file->account->remote_name, $file->remote_path)['ID'] ?? null;

            if (is_string($id) && $id !== '') {
                $file->forceFill(['drive_file_id' => $id])->save();
            }
        }

        $url = DriveEntry::driveUrl($file->drive_file_id, false, $file->account->email);

        abort_if($file->drive_file_id === null || $url === null, 404, 'Arquivo ainda não localizado no Google Drive.');

        return redirect()->away($url);
    }

    public function update(Request $request, StoredFile $file): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:1000', DisplayName::rule()],
            'folder_id' => ['sometimes', 'nullable', 'integer', 'exists:folders,id'],
        ]);

        $folderId = array_key_exists('folder_id', $data) ? ($data['folder_id'] !== null ? (int) $data['folder_id'] : null) : $file->folder_id;
        $name = isset($data['name']) ? DisplayName::normalize($data['name']) : $file->name;

        $file->forceFill([
            'folder_id' => $folderId,
            'name' => DisplayName::uniqueFileName($folderId, $name, $file->id),
        ])->save();

        $this->syncRemote($file);

        return back();
    }

    /**
     * Envia para a lixeira do Drive Central (o arquivo continua no Google).
     */
    public function trash(StoredFile $file): RedirectResponse
    {
        if ($file->status === FileStatus::Uploading) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Cancele o envio em andamento em vez de excluir.']);

            return back();
        }

        if ($file->status === FileStatus::Failed) {
            @unlink($file->stagingPath());
            $file->delete();

            return back();
        }

        $file->forceFill(['trashed_at' => now()])->save();
        $this->syncRemote($file);

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$file->name}\" foi movido para a lixeira."]);

        return back();
    }

    public function restore(StoredFile $file): RedirectResponse
    {
        $folderId = $file->folder_id && Folder::query()->whereKey($file->folder_id)->exists() ? $file->folder_id : null;

        $file->forceFill([
            'trashed_at' => null,
            'folder_id' => $folderId,
            'name' => DisplayName::uniqueFileName($folderId, $file->name, $file->id),
        ])->save();

        $this->syncRemote($file);

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$file->name}\" foi restaurado."]);

        return back();
    }

    /**
     * Exclusão definitiva (somente a partir da lixeira).
     */
    public function destroy(StoredFile $file): RedirectResponse
    {
        if ($file->trashed_at === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Mova o arquivo para a lixeira antes de excluí-lo definitivamente.']);

            return back();
        }

        $file->forceFill(['status' => FileStatus::Deleting, 'error' => null])->save();
        DeleteRemoteFile::dispatch($file->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$file->name}\" está sendo excluído definitivamente."]);

        return back();
    }

    public function retry(StoredFile $file, PlacementService $placement): RedirectResponse
    {
        if ($file->status === FileStatus::Deleting && $file->trashed_at !== null) {
            DeleteRemoteFile::dispatch($file->id);

            return back();
        }

        if ($file->status !== FileStatus::Failed) {
            return back();
        }

        if (! is_file($file->stagingPath()) || filesize($file->stagingPath()) !== $file->size) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'O arquivo temporário não existe mais. Remova este item e envie o arquivo de novo.']);

            return back();
        }

        try {
            $placement->reassign($file);
        } catch (NoSpaceAvailableException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        TransferFileToDrive::dispatch($file->id);

        return back();
    }

    /**
     * Reflete nome/pasta/lixeira no Google Drive (em segundo plano).
     */
    private function syncRemote(StoredFile $file): void
    {
        if ($file->status === FileStatus::Available) {
            SyncRemotePath::dispatch($file->id);
        }
    }

    /**
     * @return list<array{id: int, path: string}>
     */
    private function folderOptions(): array
    {
        $all = Folder::query()->get(['id', 'parent_id', 'name'])->keyBy('id');
        $options = [];

        foreach ($all as $folder) {
            $names = [];
            $node = $folder;
            $guard = 0;

            while ($node && $guard++ < 100) {
                array_unshift($names, $node->name);
                $node = $node->parent_id ? $all->get($node->parent_id) : null;
            }

            $options[] = ['id' => $folder->id, 'path' => implode(' / ', $names)];
        }

        usort($options, fn ($a, $b) => strnatcasecmp($a['path'], $b['path']));

        return $options;
    }
}
