import { router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { HttpError, request } from '@/lib/http';
import { statuses } from '@/routes/files';
import { chunk, complete, destroy, store } from '@/routes/uploads';
import type { DriveFile } from '@/types/drive';

export type UploadState =
    | 'queued'
    | 'uploading'
    | 'processing'
    | 'done'
    | 'error'
    | 'cancelled';

export type UploadItem = {
    key: string;
    file: File;
    name: string;
    size: number;
    folderId: number | null;
    sent: number;
    state: UploadState;
    error: string | null;
    serverId: string | null;
    accountLabel: string | null;
    controller: AbortController | null;
};

type InitResponse = { file: DriveFile; chunk_size: number };
type ChunkResponse = { received_bytes: number };

// Estado em nível de módulo: a fila continua ao navegar entre páginas.
const items = reactive<UploadItem[]>([]);
let running = false;

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

// O estado muda de forma assíncrona (cancelamento), então lemos sem narrowing.
const isCancelled = (item: UploadItem) =>
    (item.state as UploadState) === 'cancelled';

function reloadFiles(): void {
    // Recarga parcial: páginas que não têm essas props simplesmente ignoram.
    router.reload({
        only: ['files', 'folders', 'summary', 'accounts', 'recent'],
    });
}

async function sendChunks(item: UploadItem, chunkSize: number): Promise<void> {
    let offset = 0;

    while (offset < item.size) {
        if (isCancelled(item)) return;

        const blob = item.file.slice(
            offset,
            Math.min(offset + chunkSize, item.size),
        );
        let attempt = 0;

        for (;;) {
            try {
                const res = await request<ChunkResponse>(
                    'POST',
                    chunk.url(item.serverId!, { query: { offset } }),
                    blob,
                    item.controller!.signal,
                );
                offset = res.received_bytes;
                break;
            } catch (error) {
                if ((error as Error).name === 'AbortError') return;

                // Servidor informa onde parou: retoma de lá.
                if (
                    error instanceof HttpError &&
                    error.status === 409 &&
                    typeof error.body.received_bytes === 'number'
                ) {
                    offset = error.body.received_bytes;
                    break;
                }

                const retryable =
                    !(error instanceof HttpError) ||
                    error.status >= 500 ||
                    error.status === 0;

                if (!retryable || ++attempt > 5) throw error;

                await sleep(1000 * attempt * attempt);
            }
        }

        item.sent = offset;
    }
}

async function waitForDrive(item: UploadItem): Promise<void> {
    for (let i = 0; i < 7200; i++) {
        if (isCancelled(item)) return;

        await sleep(i < 10 ? 1500 : 4000);

        try {
            const res = await request<{ files: DriveFile[] }>(
                'GET',
                statuses.url({ query: { ids: [item.serverId!] } }),
            );
            const file = res.files[0];

            if (!file) {
                item.state = 'error';
                item.error = 'O arquivo foi removido.';

                return;
            }

            if (file.status === 'available') {
                item.state = 'done';

                return;
            }

            if (file.status === 'failed') {
                item.state = 'error';
                item.error = file.error ?? 'Falha ao enviar ao Google Drive.';

                return;
            }
        } catch {
            // Falha temporária de rede: continua tentando.
        }
    }
}

async function process(item: UploadItem): Promise<void> {
    item.state = 'uploading';
    item.controller = new AbortController();

    try {
        const init = await request<InitResponse>('POST', store.url(), {
            name: item.name,
            size: item.size,
            mime_type: item.file.type || null,
            folder_id: item.folderId,
        });

        item.serverId = init.file.id;
        item.accountLabel = init.file.account?.label ?? null;

        await sendChunks(item, init.chunk_size);

        if (isCancelled(item)) return;

        await request('POST', complete.url(item.serverId));
        item.state = 'processing';
        reloadFiles();

        await waitForDrive(item);
    } catch (error) {
        if ((error as Error).name === 'AbortError' || isCancelled(item)) return;

        item.state = 'error';
        item.error =
            error instanceof Error ? error.message : 'Erro desconhecido.';
    } finally {
        item.controller = null;
        reloadFiles();
    }
}

async function pump(): Promise<void> {
    if (running) return;

    running = true;

    try {
        let next: UploadItem | undefined;

        while ((next = items.find((i) => i.state === 'queued'))) {
            await process(next);
        }
    } finally {
        running = false;
    }
}

export function useUploads() {
    function add(files: FileList | File[], folderId: number | null): void {
        for (const file of Array.from(files)) {
            items.push({
                key: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                file,
                name: file.name,
                size: file.size,
                folderId,
                sent: 0,
                state: 'queued',
                error: null,
                serverId: null,
                accountLabel: null,
                controller: null,
            });
        }

        void pump();
    }

    async function cancel(item: UploadItem): Promise<void> {
        const wasUploading = item.state === 'uploading';
        item.state = 'cancelled';
        item.controller?.abort();

        if (wasUploading && item.serverId) {
            await request('DELETE', destroy.url(item.serverId)).catch(
                () => undefined,
            );
        }
    }

    function clearFinished(): void {
        for (let i = items.length - 1; i >= 0; i--) {
            if (['done', 'error', 'cancelled'].includes(items[i].state)) {
                items.splice(i, 1);
            }
        }
    }

    const active = computed(
        () =>
            items.filter((i) =>
                ['queued', 'uploading', 'processing'].includes(i.state),
            ).length,
    );

    return { items, add, cancel, clearFinished, active };
}
