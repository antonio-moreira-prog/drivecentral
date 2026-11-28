<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronRight,
    CloudUpload,
    Download,
    FileText,
    Folder as FolderIcon,
    FolderInput,
    FolderPlus,
    Loader2,
    MoreHorizontal,
    Pencil,
    RotateCw,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useUploads } from '@/composables/useUploads';
import { formatBytes, formatDate } from '@/lib/format';
import {
    download,
    folder as folderRoute,
    index as filesIndex,
    retry,
    trash,
    update,
} from '@/routes/files';
import {
    destroy as destroyFolder,
    store as storeFolder,
    update as updateFolder,
} from '@/routes/folders';
import type { DriveFile, FolderItem, FolderOption } from '@/types/drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Arquivos', href: filesIndex() }] },
});

const props = defineProps<{
    folder: { id: number; name: string; parent_id: number | null } | null;
    breadcrumbs: { id: number; name: string }[];
    folders: FolderItem[];
    files: DriveFile[];
    allFolders: FolderOption[];
}>();

const { add } = useUploads();
const fileInput = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
let dragDepth = 0;

const currentFolderId = computed(() => props.folder?.id ?? null);
const isEmpty = computed(
    () => props.folders.length === 0 && props.files.length === 0,
);

function pickFiles() {
    fileInput.value?.click();
}

function onPicked(event: Event) {
    const input = event.target as HTMLInputElement;

    if (input.files?.length) add(input.files, currentFolderId.value);

    input.value = '';
}

function onDragEnter(e: DragEvent) {
    if (!e.dataTransfer?.types.includes('Files')) return;
    dragDepth++;
    dragging.value = true;
}

function onDragLeave() {
    dragDepth = Math.max(0, dragDepth - 1);
    if (dragDepth === 0) dragging.value = false;
}

function onDrop(e: DragEvent) {
    dragDepth = 0;
    dragging.value = false;
    const files = Array.from(e.dataTransfer?.files ?? []).filter(
        (f) => f.size > 0 || f.type !== '',
    );

    if (files.length) add(files, currentFolderId.value);
}

// ---- Pastas
function newFolder() {
    const name = window.prompt('Nome da nova pasta:');

    if (name?.trim()) {
        router.post(
            storeFolder.url(),
            { name, parent_id: currentFolderId.value },
            { preserveScroll: true },
        );
    }
}

function renameFolder(item: FolderItem) {
    const name = window.prompt('Novo nome da pasta:', item.name);

    if (name?.trim() && name !== item.name) {
        router.patch(
            updateFolder.url(item.id),
            { name },
            { preserveScroll: true },
        );
    }
}

function deleteFolder(item: FolderItem) {
    if (
        window.confirm(
            `Excluir a pasta "${item.name}"? Ela precisa estar vazia.`,
        )
    ) {
        router.delete(destroyFolder.url(item.id), { preserveScroll: true });
    }
}

// ---- Arquivos
function renameFile(file: DriveFile) {
    const name = window.prompt('Novo nome do arquivo:', file.name);

    if (name?.trim() && name !== file.name) {
        router.patch(update.url(file.id), { name }, { preserveScroll: true });
    }
}

function trashFile(file: DriveFile) {
    const message =
        file.status === 'failed'
            ? `Remover "${file.name}"? O envio falhou; o arquivo temporário será apagado.`
            : `Mover "${file.name}" para a lixeira? Você pode restaurá-lo depois.`;

    if (window.confirm(message)) {
        router.post(trash.url(file.id), {}, { preserveScroll: true });
    }
}

const moving = ref<DriveFile | null>(null);
const moveTarget = ref<string>('root');

function openMove(file: DriveFile) {
    moving.value = file;
    moveTarget.value = file.folder_id ? String(file.folder_id) : 'root';
}

function confirmMove() {
    if (!moving.value) return;

    router.patch(
        update.url(moving.value.id),
        {
            folder_id:
                moveTarget.value === 'root' ? null : Number(moveTarget.value),
        },
        { preserveScroll: true, onSuccess: () => (moving.value = null) },
    );
}

// ---- Atualização automática enquanto houver envios ao Google
const pending = computed(() =>
    props.files.some((f) =>
        ['uploading', 'staged', 'transferring', 'deleting'].includes(f.status),
    ),
);
let poller: ReturnType<typeof setInterval> | null = null;

function syncPolling() {
    if (pending.value && !poller) {
        poller = setInterval(() => router.reload({ only: ['files'] }), 4000);
    } else if (!pending.value && poller) {
        clearInterval(poller);
        poller = null;
    }
}

watch(pending, syncPolling);
onMounted(syncPolling);
onBeforeUnmount(() => poller && clearInterval(poller));

function statusClass(file: DriveFile): string {
    switch (file.status) {
        case 'available':
            return 'hidden';
        case 'failed':
            return 'bg-destructive/10 text-destructive';
        default:
            return 'bg-brand-soft text-primary';
    }
}
</script>

<template>
    <Head :title="folder ? folder.name : 'Arquivos'" />

    <div
        class="relative mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4 md:p-6"
        @dragenter.prevent="onDragEnter"
        @dragover.prevent
        @dragleave.prevent="onDragLeave"
        @drop.prevent="onDrop"
    >
        <div>
            <p class="eyebrow">
                {{ folder ? 'Pasta atual' : 'Seus arquivos' }}
            </p>
            <h1 class="display mt-1 text-2xl">
                {{ folder ? folder.name : 'Meus arquivos' }}
            </h1>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                class="flex min-w-0 items-center gap-1 text-sm"
                aria-label="Caminho"
            >
                <Link
                    :href="filesIndex()"
                    class="rounded px-1.5 py-1 font-medium hover:bg-muted"
                    :class="folder ? 'text-muted-foreground' : ''"
                >
                    Meus arquivos
                </Link>
                <template v-for="(crumb, i) in breadcrumbs" :key="crumb.id">
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <Link
                        :href="folderRoute(crumb.id)"
                        class="truncate rounded px-1.5 py-1 hover:bg-muted"
                        :class="
                            i === breadcrumbs.length - 1
                                ? 'font-medium'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ crumb.name }}
                    </Link>
                </template>
            </nav>

            <div class="flex gap-2">
                <Button variant="outline" @click="newFolder"
                    ><FolderPlus class="size-4" /> Nova pasta</Button
                >
                <Button @click="pickFiles"
                    ><CloudUpload class="size-4" /> Enviar arquivos</Button
                >
                <input
                    ref="fileInput"
                    type="file"
                    multiple
                    class="hidden"
                    @change="onPicked"
                />
            </div>
        </div>

        <div
            v-if="isEmpty"
            class="panel flex flex-1 flex-col items-center justify-center border-dashed py-16 text-center"
        >
            <CloudUpload class="size-8 text-muted-foreground" />
            <p class="mt-3 font-medium">Esta pasta está vazia</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Arraste arquivos para cá ou use "Enviar arquivos".
            </p>
        </div>

        <div v-else class="panel overflow-hidden">
            <table class="w-full table-fixed text-sm">
                <thead
                    class="border-b bg-surface-alt text-left text-xs text-text-secondary"
                >
                    <tr>
                        <th class="px-4 py-2 font-medium">Nome</th>
                        <th
                            class="hidden w-40 px-4 py-2 font-medium md:table-cell"
                        >
                            Conta
                        </th>
                        <th class="w-28 px-4 py-2 text-right font-medium">
                            Tamanho
                        </th>
                        <th
                            class="hidden w-40 px-4 py-2 text-right font-medium lg:table-cell"
                        >
                            Enviado em
                        </th>
                        <th class="w-12 px-2 py-2">
                            <span class="sr-only">Ações</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="item in folders"
                        :key="`d${item.id}`"
                        class="group bg-card hover:bg-muted/40"
                    >
                        <td class="px-4 py-2.5">
                            <Link
                                :href="folderRoute(item.id)"
                                class="flex min-w-0 items-center gap-3"
                            >
                                <FolderIcon
                                    class="size-4 shrink-0 fill-primary/15 text-primary"
                                />
                                <span class="truncate font-medium">{{
                                    item.name
                                }}</span>
                            </Link>
                        </td>
                        <td
                            class="hidden px-4 py-2.5 text-muted-foreground md:table-cell"
                        >
                            —
                        </td>
                        <td
                            class="px-4 py-2.5 text-right text-muted-foreground tabular-nums"
                        >
                            {{ item.items }} item(s)
                        </td>
                        <td class="hidden px-4 py-2.5 lg:table-cell" />
                        <td class="px-2 py-1.5 text-right">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        aria-label="Ações da pasta"
                                        ><MoreHorizontal class="size-4"
                                    /></Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        @select="renameFolder(item)"
                                        ><Pencil class="mr-2 size-4" />
                                        Renomear</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        class="text-destructive"
                                        @select="deleteFolder(item)"
                                        ><Trash2 class="mr-2 size-4" /> Excluir
                                        pasta</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </td>
                    </tr>

                    <tr
                        v-for="file in files"
                        :key="file.id"
                        class="bg-card hover:bg-muted/40"
                    >
                        <td class="px-4 py-2.5">
                            <div class="flex min-w-0 items-center gap-3">
                                <Loader2
                                    v-if="
                                        [
                                            'uploading',
                                            'staged',
                                            'transferring',
                                            'deleting',
                                        ].includes(file.status)
                                    "
                                    class="size-4 shrink-0 animate-spin text-muted-foreground"
                                />
                                <FileText
                                    v-else
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <div class="min-w-0">
                                    <a
                                        v-if="file.status === 'available'"
                                        :href="download.url(file.id)"
                                        class="block truncate font-medium hover:underline"
                                        :title="file.name"
                                        >{{ file.name }}</a
                                    >
                                    <span
                                        v-else
                                        class="block truncate font-medium"
                                        :title="file.name"
                                        >{{ file.name }}</span
                                    >
                                    <span
                                        v-if="file.status !== 'available'"
                                        class="mt-0.5 inline-flex max-w-full rounded px-1.5 py-0.5 text-[11px]"
                                        :class="statusClass(file)"
                                        :title="file.error ?? ''"
                                    >
                                        <span class="truncate">{{
                                            file.status === 'failed' &&
                                            file.error
                                                ? file.error
                                                : file.status_label
                                        }}</span>
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td
                            class="hidden truncate px-4 py-2.5 text-muted-foreground md:table-cell"
                        >
                            {{ file.account?.label ?? '—' }}
                        </td>
                        <td
                            class="px-4 py-2.5 text-right text-muted-foreground tabular-nums"
                        >
                            {{ formatBytes(file.size) }}
                        </td>
                        <td
                            class="hidden px-4 py-2.5 text-right text-muted-foreground lg:table-cell"
                        >
                            {{ formatDate(file.uploaded_at) }}
                        </td>
                        <td class="px-2 py-1.5 text-right">
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        aria-label="Ações do arquivo"
                                        ><MoreHorizontal class="size-4"
                                    /></Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        v-if="file.preview"
                                        as-child
                                    >
                                        <a
                                            :href="`/files/${file.id}/preview`"
                                            target="_blank"
                                            rel="noopener"
                                            >Visualizar</a
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="file.in_drive"
                                        as-child
                                    >
                                        <a
                                            :href="`/files/${file.id}/drive`"
                                            target="_blank"
                                            rel="noopener"
                                            >Abrir no Google Drive</a
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="file.status === 'available'"
                                        as-child
                                    >
                                        <a :href="download.url(file.id)"
                                            ><Download class="mr-2 size-4" />
                                            Baixar</a
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="file.status === 'failed'"
                                        @select="
                                            router.post(
                                                retry.url(file.id),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        "
                                    >
                                        <RotateCw class="mr-2 size-4" /> Tentar
                                        enviar de novo
                                    </DropdownMenuItem>
                                    <DropdownMenuItem @select="renameFile(file)"
                                        ><Pencil class="mr-2 size-4" />
                                        Renomear</DropdownMenuItem
                                    >
                                    <DropdownMenuItem @select="openMove(file)"
                                        ><FolderInput class="mr-2 size-4" />
                                        Mover para…</DropdownMenuItem
                                    >
                                    <template
                                        v-if="
                                            file.status === 'available' ||
                                            file.status === 'failed'
                                        "
                                    >
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            class="text-destructive"
                                            @select="trashFile(file)"
                                        >
                                            <Trash2 class="mr-2 size-4" />
                                            {{
                                                file.status === 'failed'
                                                    ? 'Remover'
                                                    : 'Mover para a lixeira'
                                            }}
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="dragging"
            class="pointer-events-none absolute inset-2 flex items-center justify-center rounded-lg border-2 border-dashed border-primary bg-background/85"
        >
            <div class="text-center">
                <CloudUpload class="mx-auto size-8 text-primary" />
                <p class="mt-2 font-medium">
                    Solte para enviar{{
                        folder ? ` para "${folder.name}"` : ''
                    }}
                </p>
            </div>
        </div>

        <Dialog
            :open="moving !== null"
            @update:open="(v) => !v && (moving = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Mover arquivo</DialogTitle>
                    <DialogDescription>
                        "{{ moving?.name }}". Pastas são virtuais: mover é
                        instantâneo e não envia nada ao Google.
                    </DialogDescription>
                </DialogHeader>
                <select
                    v-model="moveTarget"
                    class="h-9 w-full rounded-md border bg-background px-3 text-sm"
                    aria-label="Pasta de destino"
                >
                    <option value="root">Meus arquivos (raiz)</option>
                    <option
                        v-for="opt in allFolders"
                        :key="opt.id"
                        :value="String(opt.id)"
                    >
                        {{ opt.path }}
                    </option>
                </select>
                <DialogFooter>
                    <Button variant="ghost" @click="moving = null"
                        >Cancelar</Button
                    >
                    <Button @click="confirmMove">Mover</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
