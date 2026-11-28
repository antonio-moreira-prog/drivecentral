<?php

namespace App\Http\Controllers\Drive;

use App\Enums\FileStatus;
use App\Http\Controllers\Controller;
use App\Jobs\TransferFileToDrive;
use App\Models\StoredFile;
use App\Services\Storage\NoSpaceAvailableException;
use App\Services\Storage\PlacementService;
use App\Support\Bytes;
use App\Support\DisplayName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Upload em partes (chunks): o navegador envia pedaços de 8 MiB para um
 * arquivo de staging privado (fora do webroot). Ao completar, um job envia o
 * arquivo para a conta Google já reservada.
 */
class UploadController extends Controller
{
    public function store(Request $request, PlacementService $placement): JsonResponse
    {
        $max = (int) config('drivecentral.uploads.max_file_size');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:1000', DisplayName::rule()],
            'size' => ['required', 'integer', 'min:0', 'max:'.$max],
            'mime_type' => ['nullable', 'string', 'max:150'],
            'folder_id' => ['nullable', 'integer', 'exists:folders,id'],
        ], [
            'size.max' => 'O arquivo excede o limite de '.Bytes::human($max).' por arquivo.',
        ]);

        $staging = (string) config('drivecentral.uploads.staging_path');

        if (! is_dir($staging) && ! @mkdir($staging, 0700, true) && ! is_dir($staging)) {
            return response()->json(['message' => 'A pasta temporária de uploads não está disponível.'], 500);
        }

        $freeDisk = @disk_free_space($staging);
        $needed = (int) $data['size'] + (int) config('drivecentral.uploads.staging_free_margin');

        if ($freeDisk !== false && $freeDisk < $needed) {
            return response()->json([
                'message' => 'Espaço insuficiente no disco deste computador para preparar o envio ('.Bytes::human((int) $freeDisk).' livres). Libere espaço e tente novamente.',
            ], 507);
        }

        $folderId = isset($data['folder_id']) ? (int) $data['folder_id'] : null;
        $name = DisplayName::uniqueFileName($folderId, DisplayName::normalize($data['name']));
        $mime = isset($data['mime_type']) && preg_match('#^[\w.+-]+/[\w.+-]+$#', $data['mime_type']) ? $data['mime_type'] : null;

        try {
            $file = $placement->reserve([
                'name' => $name,
                'size' => (int) $data['size'],
                'mime_type' => $mime,
                'folder_id' => $folderId,
            ]);
        } catch (NoSpaceAvailableException $e) {
            return response()->json(['message' => $e->getMessage()], 507);
        }

        touch($file->stagingPath());
        @chmod($file->stagingPath(), 0600);

        return response()->json([
            'file' => $file->load('account')->toPublicArray(),
            'chunk_size' => (int) config('drivecentral.uploads.chunk_size'),
        ], 201);
    }

    public function chunk(Request $request, StoredFile $file): JsonResponse
    {
        $chunkSize = (int) config('drivecentral.uploads.chunk_size');
        $rawOffset = $request->query('offset');
        $offset = is_string($rawOffset) && ctype_digit($rawOffset) ? (int) $rawOffset : -1;

        if ($offset < 0) {
            return response()->json(['message' => 'Parâmetro offset inválido.'], 422);
        }

        if ($file->status !== FileStatus::Uploading) {
            return response()->json(['message' => 'Este upload não está mais aceitando dados.'], 409);
        }

        return Cache::lock("drivecentral:upload:{$file->id}", 60)->block(15, function () use ($request, $file, $offset, $chunkSize) {
            $file->refresh();

            // Reenvio de uma parte já recebida (ex.: rede caiu após gravar).
            if ($offset < $file->received_bytes) {
                return response()->json(['received_bytes' => $file->received_bytes]);
            }

            if ($offset > $file->received_bytes) {
                return response()->json([
                    'message' => 'Parte fora de ordem.',
                    'received_bytes' => $file->received_bytes,
                ], 409);
            }

            $path = $file->stagingPath();
            $input = $request->getContent(true);
            $out = @fopen($path, 'c');

            if (! is_resource($input) || ! $out) {
                return response()->json(['message' => 'Não foi possível gravar o arquivo temporário.'], 500);
            }

            fseek($out, $offset);
            $limit = min($chunkSize, $file->size - $offset);
            $written = stream_copy_to_stream($input, $out, $limit + 1);

            if ($written === false || $written > $limit) {
                ftruncate($out, $offset);
                fclose($out);

                return response()->json(['message' => 'Parte maior que o permitido.'], 413);
            }

            ftruncate($out, max($offset, $offset + $written));
            fflush($out);
            fclose($out);

            $file->forceFill(['received_bytes' => $offset + $written])->save();

            return response()->json(['received_bytes' => $file->received_bytes]);
        });
    }

    public function complete(StoredFile $file): JsonResponse
    {
        if ($file->status !== FileStatus::Uploading) {
            return response()->json(['message' => 'Este upload já foi finalizado.'], 409);
        }

        clearstatcache(true, $file->stagingPath());

        if ($file->received_bytes !== $file->size || ! is_file($file->stagingPath()) || filesize($file->stagingPath()) !== $file->size) {
            return response()->json([
                'message' => 'O arquivo ainda não foi recebido por completo.',
                'received_bytes' => $file->received_bytes,
            ], 409);
        }

        $file->forceFill(['status' => FileStatus::Staged])->save();

        TransferFileToDrive::dispatch($file->id);

        return response()->json(['file' => $file->load('account')->toPublicArray()]);
    }

    /**
     * Cancela um upload ainda não concluído (libera a reserva).
     */
    public function destroy(StoredFile $file): JsonResponse
    {
        if (! in_array($file->status, [FileStatus::Uploading, FileStatus::Failed], true)) {
            return response()->json(['message' => 'Este arquivo não pode ser cancelado agora.'], 409);
        }

        @unlink($file->stagingPath());
        $file->delete();

        return response()->json(['deleted' => true]);
    }
}
