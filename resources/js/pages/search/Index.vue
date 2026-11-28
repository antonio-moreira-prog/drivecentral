<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronRight,
    Download,
    ExternalLink,
    FileText,
    Folder as FolderIcon,
    FolderOpen,
    Loader2,
    RefreshCw,
    Search,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBytes, formatDate, relativeTime } from '@/lib/format';
import { index as accountsIndex } from '@/routes/accounts';
import {
    download,
    folder as folderRoute,
    index as filesIndex,
} from '@/routes/files';
import { index as searchIndex, reindex } from '@/routes/search';
import type {
    DriveSearchResult,
    SearchIndexAccount,
    SystemSearchResult,
} from '@/types/drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Buscar', href: searchIndex() }] },
});

const props = defineProps<{
    query: string;
    minLength: number;
    driveResults: DriveSearchResult[];
    systemResults: SystemSearchResult[];
    maxResults: number;
    accounts: SearchIndexAccount[];
}>();

const term = ref(props.query);
const loading = ref(false);
const reindexing = ref(false);

const searched = computed(() => props.query.length >= props.minLength);
const indexable = computed(() => props.accounts.filter((a) => a.can_index));
const needsReconnect = computed(() =>
    props.accounts.filter((a) => !a.can_index),
);
const busy = computed(() =>
    props.accounts.some(
        (a) => a.index_status === 'queued' || a.index_status === 'running',
    ),
);
const neverIndexed = computed(
    () =>
        indexable.value.length > 0 &&
        indexable.value.every((a) => a.indexed_at === null),
);

let debounce: ReturnType<typeof setTimeout> | null = null;

watch(term, (value) => {
    if (debounce) clearTimeout(debounce);

    debounce = setTimeout(() => {
        const q = value.trim();

        if (q === props.query) return;

        router.get(searchIndex.url(), q === '' ? {} : { q }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['query', 'driveResults', 'systemResults'],
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    }, 350);
});

// Enquanto alguma conta indexa, atualiza a situação (e os resultados).
let poller: ReturnType<typeof setInterval> | null = null;

watch(
    busy,
    (value) => {
        if (value && !poller) {
            poller = setInterval(
                () => router.reload({ only: ['accounts', 'driveResults'] }),
                4000,
            );
        } else if (!value && poller) {
            clearInterval(poller);
            poller = null;
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (poller) clearInterval(poller);
    if (debounce) clearTimeout(debounce);
});

function doReindex() {
    reindexing.value = true;
    router.post(
        reindex.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (reindexing.value = false),
        },
    );
}

function accountStatus(a: SearchIndexAccount): string {
    if (!a.can_index) return 'precisa reconectar';
    if (a.index_status === 'queued') return 'na fila…';
    if (a.index_status === 'running') return 'indexando…';
    if (a.index_status === 'failed') return 'falhou';
    if (a.indexed_at === null) return 'ainda não indexada';

    return `${(a.indexed_count ?? 0).toLocaleString('pt-BR')} itens · ${relativeTime(a.indexed_at)}`;
}
</script>

<template>
    <Head title="Buscar" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Buscar arquivos</h1>
            <p class="text-sm text-muted-foreground">
                Procura pelo nome em todas as contas Google, inclusive nos
                arquivos que já estavam no Drive antes do Drive Central, e
                mostra em qual conta e pasta cada um está.
            </p>
        </div>

        <div class="relative">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="term"
                type="search"
                autofocus
                placeholder="Ex.: prova.doc"
                aria-label="Nome do arquivo ou pasta"
                class="h-11 pr-10 pl-9 text-base"
            />
            <Loader2
                v-if="loading"
                class="absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
            />
        </div>

        <!-- Situação do índice -->
        <div class="rounded-xl border bg-card p-3 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-x-4 gap-y-1">
                    <span
                        v-for="a in accounts"
                        :key="a.id"
                        class="inline-flex items-center gap-1.5"
                        :title="a.index_error ?? a.email ?? ''"
                    >
                        <Loader2
                            v-if="
                                a.index_status === 'queued' ||
                                a.index_status === 'running'
                            "
                            class="size-3.5 animate-spin text-muted-foreground"
                        />
                        <AlertTriangle
                            v-else-if="
                                !a.can_index || a.index_status === 'failed'
                            "
                            class="size-3.5 text-amber-600 dark:text-amber-400"
                        />
                        <span class="font-medium">{{ a.label }}</span>
                        <span class="text-muted-foreground">{{
                            accountStatus(a)
                        }}</span>
                    </span>
                    <span
                        v-if="accounts.length === 0"
                        class="text-muted-foreground"
                    >
                        Nenhuma conta Google conectada.
                    </span>
                </div>
                <Button
                    v-if="indexable.length > 0"
                    variant="outline"
                    size="sm"
                    :disabled="reindexing || busy"
                    @click="doReindex"
                >
                    <RefreshCw
                        class="size-4"
                        :class="reindexing || busy ? 'animate-spin' : ''"
                    />
                    Atualizar índice
                </Button>
            </div>

            <p
                v-for="a in accounts.filter(
                    (x) => x.can_index && x.index_status === 'failed',
                )"
                :key="`err-${a.id}`"
                class="mt-2 rounded-md bg-destructive/10 p-2 text-xs text-destructive"
            >
                {{ a.label }}: {{ a.index_error }}
            </p>

            <p
                v-if="needsReconnect.length > 0"
                class="mt-2 rounded-md bg-amber-500/10 p-2 text-xs text-amber-800 dark:text-amber-300"
            >
                {{ needsReconnect.map((a) => a.label).join(', ') }}
                {{
                    needsReconnect.length === 1
                        ? 'foi conectada'
                        : 'foram conectadas'
                }}
                só com a permissão antiga: a busca encontra apenas o que foi
                enviado pelo Drive Central. Para buscar também os arquivos que
                já existiam, use
                <Link :href="accountsIndex()" class="font-medium underline"
                    >Contas Google → Reconectar</Link
                >
                (os arquivos já enviados continuam intactos).
            </p>

            <p
                v-else-if="neverIndexed && !busy"
                class="mt-2 text-xs text-muted-foreground"
            >
                O índice ainda não foi montado. Clique em "Atualizar índice".
            </p>
        </div>

        <template v-if="searched">
            <!-- Arquivos que já existiam no Google Drive -->
            <section class="space-y-2">
                <h2 class="text-sm font-medium text-muted-foreground">
                    No Google Drive
                    <span class="tabular-nums"
                        >({{ driveResults.length }})</span
                    >
                </h2>

                <div
                    v-if="driveResults.length === 0"
                    class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    Nada com "{{ query }}" no nome.
                </div>

                <div v-else class="overflow-hidden rounded-xl border">
                    <table class="w-full table-fixed text-sm">
                        <thead
                            class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">Nome</th>
                                <th
                                    class="hidden w-44 px-4 py-2 font-medium md:table-cell"
                                >
                                    Conta
                                </th>
                                <th
                                    class="hidden w-24 px-4 py-2 text-right font-medium lg:table-cell"
                                >
                                    Tamanho
                                </th>
                                <th class="w-44 px-4 py-2">
                                    <span class="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="item in driveResults"
                                :key="item.id"
                                class="bg-card"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <FolderIcon
                                            v-if="item.is_dir"
                                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                        />
                                        <FileText
                                            v-else
                                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                        />
                                        <div class="min-w-0">
                                            <span
                                                class="block truncate font-medium"
                                                :title="item.name"
                                                >{{ item.name }}</span
                                            >
                                            <span
                                                class="flex min-w-0 flex-wrap items-center gap-0.5 text-xs text-muted-foreground"
                                                :title="`Meu Drive/${item.path}`"
                                            >
                                                <span>Meu Drive</span>
                                                <template
                                                    v-for="(
                                                        part, i
                                                    ) in item.location"
                                                    :key="i"
                                                >
                                                    <ChevronRight
                                                        class="size-3 shrink-0"
                                                    />
                                                    <span class="truncate">{{
                                                        part
                                                    }}</span>
                                                </template>
                                            </span>
                                            <span
                                                class="block truncate text-xs text-muted-foreground md:hidden"
                                                >{{ item.account.label }}</span
                                            >
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden px-4 py-2.5 md:table-cell">
                                    <span class="block truncate">{{
                                        item.account.label
                                    }}</span>
                                    <span
                                        v-if="item.account.email"
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{ item.account.email }}</span
                                    >
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-right text-muted-foreground tabular-nums lg:table-cell"
                                    :title="formatDate(item.modified_at)"
                                >
                                    {{
                                        item.is_dir
                                            ? '—'
                                            : formatBytes(item.size)
                                    }}
                                </td>
                                <td class="px-4 py-1.5 text-right">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            v-if="item.folder_url"
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                        >
                                            <a
                                                :href="item.folder_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                title="Abrir no Google Drive a pasta onde o item está"
                                            >
                                                <FolderOpen class="size-4" />
                                                Pasta
                                            </a>
                                        </Button>
                                        <Button
                                            v-if="item.open_url"
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                        >
                                            <a
                                                :href="item.open_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                title="Abrir no Google Drive"
                                            >
                                                <ExternalLink class="size-4" />
                                                Abrir
                                            </a>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p
                    v-if="driveResults.length >= maxResults"
                    class="text-xs text-muted-foreground"
                >
                    Mostrando os primeiros {{ maxResults }} resultados. Digite
                    mais palavras do nome para refinar.
                </p>
            </section>

            <!-- Arquivos enviados pelo Drive Central -->
            <section class="space-y-2">
                <h2 class="text-sm font-medium text-muted-foreground">
                    Enviados pelo Drive Central
                    <span class="tabular-nums"
                        >({{ systemResults.length }})</span
                    >
                </h2>

                <div
                    v-if="systemResults.length === 0"
                    class="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    Nada com "{{ query }}" no nome.
                </div>

                <div v-else class="overflow-hidden rounded-xl border">
                    <table class="w-full table-fixed text-sm">
                        <thead
                            class="border-b bg-muted/40 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">Nome</th>
                                <th
                                    class="hidden w-44 px-4 py-2 font-medium md:table-cell"
                                >
                                    Conta
                                </th>
                                <th
                                    class="hidden w-24 px-4 py-2 text-right font-medium lg:table-cell"
                                >
                                    Tamanho
                                </th>
                                <th class="w-44 px-4 py-2">
                                    <span class="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="file in systemResults"
                                :key="file.id"
                                class="bg-card"
                            >
                                <td class="px-4 py-2.5">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <FileText
                                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                        />
                                        <div class="min-w-0">
                                            <span
                                                class="block truncate font-medium"
                                                :title="file.name"
                                                >{{ file.name }}</span
                                            >
                                            <span
                                                class="flex min-w-0 flex-wrap items-center gap-0.5 text-xs text-muted-foreground"
                                            >
                                                <span>Drive Central</span>
                                                <template
                                                    v-for="(
                                                        part, i
                                                    ) in file.location"
                                                    :key="i"
                                                >
                                                    <ChevronRight
                                                        class="size-3 shrink-0"
                                                    />
                                                    <span class="truncate">{{
                                                        part
                                                    }}</span>
                                                </template>
                                                <span
                                                    v-if="
                                                        file.status !==
                                                        'available'
                                                    "
                                                    class="ml-1"
                                                    >·
                                                    {{
                                                        file.status_label
                                                    }}</span
                                                >
                                            </span>
                                            <span
                                                class="block truncate text-xs text-muted-foreground md:hidden"
                                                >{{
                                                    file.account?.label ?? '—'
                                                }}</span
                                            >
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden px-4 py-2.5 md:table-cell">
                                    <span class="block truncate">{{
                                        file.account?.label ?? '—'
                                    }}</span>
                                    <span
                                        v-if="file.account?.email"
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{ file.account.email }}</span
                                    >
                                </td>
                                <td
                                    class="hidden px-4 py-2.5 text-right text-muted-foreground tabular-nums lg:table-cell"
                                >
                                    {{ formatBytes(file.size) }}
                                </td>
                                <td class="px-4 py-1.5 text-right">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="
                                                    file.folder_id
                                                        ? folderRoute(
                                                              file.folder_id,
                                                          )
                                                        : filesIndex()
                                                "
                                            >
                                                <FolderOpen class="size-4" />
                                                Pasta
                                            </Link>
                                        </Button>
                                        <Button
                                            v-if="file.status === 'available'"
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                        >
                                            <a :href="download.url(file.id)">
                                                <Download class="size-4" />
                                                Baixar
                                            </a>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <p
            v-else-if="term.trim().length > 0"
            class="text-center text-sm text-muted-foreground"
        >
            Digite pelo menos {{ minLength }} letras.
        </p>
    </div>
</template>
