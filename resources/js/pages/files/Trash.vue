<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileText, Loader2, RotateCcw, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { formatBytes, formatDate } from '@/lib/format';
import { destroy, restore, retry } from '@/routes/files';
import { index } from '@/routes/trash';
import type { DriveFile } from '@/types/drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Lixeira', href: index() }] },
});

defineProps<{ files: DriveFile[] }>();

function destroyForever(file: DriveFile) {
    const ok = window.confirm(
        `Excluir "${file.name}" definitivamente?\n\n` +
            `O arquivo será apagado da conta Google "${file.account?.label ?? ''}" e não poderá ser recuperado.`,
    );

    if (ok) router.delete(destroy.url(file.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Lixeira" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-4 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Lixeira</h1>
            <p class="text-sm text-muted-foreground">
                Itens aqui continuam ocupando espaço no Google até serem
                excluídos definitivamente.
            </p>
        </div>

        <div
            v-if="files.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            A lixeira está vazia.
        </div>

        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full table-fixed text-sm">
                <thead
                    class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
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
                            Na lixeira desde
                        </th>
                        <th class="w-64 px-4 py-2">
                            <span class="sr-only">Ações</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="file in files" :key="file.id" class="bg-card">
                        <td class="px-4 py-2.5">
                            <div class="flex min-w-0 items-center gap-3">
                                <Loader2
                                    v-if="file.status === 'deleting'"
                                    class="size-4 shrink-0 animate-spin text-muted-foreground"
                                />
                                <FileText
                                    v-else
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <div class="min-w-0">
                                    <span class="block truncate font-medium">{{
                                        file.name
                                    }}</span>
                                    <span
                                        v-if="file.error"
                                        class="block truncate text-xs text-destructive"
                                        :title="file.error"
                                        >{{ file.error }}</span
                                    >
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
                            {{ formatDate(file.trashed_at) }}
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <div
                                v-if="file.status !== 'deleting'"
                                class="flex justify-end gap-1"
                            >
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    @click="
                                        router.post(
                                            restore.url(file.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    "
                                >
                                    <RotateCcw class="size-4" /> Restaurar
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive hover:text-destructive"
                                    @click="destroyForever(file)"
                                >
                                    <Trash2 class="size-4" /> Excluir
                                </Button>
                            </div>
                            <Button
                                v-else-if="file.error"
                                variant="ghost"
                                size="sm"
                                @click="
                                    router.post(
                                        retry.url(file.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                "
                            >
                                Tentar excluir de novo
                            </Button>
                            <span v-else class="text-xs text-muted-foreground"
                                >Excluindo…</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
