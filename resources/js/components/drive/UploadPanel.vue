<script setup lang="ts">
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    CircleAlert,
    Loader2,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useUploads } from '@/composables/useUploads';
import type { UploadItem } from '@/composables/useUploads';
import { formatBytes, percent } from '@/lib/format';

const { items, cancel, clearFinished, active } = useUploads();
const collapsed = ref(false);

const title = computed(() =>
    active.value > 0
        ? `Enviando ${active.value} arquivo(s)`
        : 'Envios concluídos',
);

function label(item: UploadItem): string {
    switch (item.state) {
        case 'queued':
            return 'Na fila';
        case 'uploading':
            return `${formatBytes(item.sent)} de ${formatBytes(item.size)}`;
        case 'processing':
            return item.accountLabel
                ? `Enviando para ${item.accountLabel}…`
                : 'Enviando ao Google…';
        case 'done':
            return item.accountLabel
                ? `Salvo em ${item.accountLabel}`
                : 'Concluído';
        case 'cancelled':
            return 'Cancelado';
        default:
            return item.error ?? 'Falhou';
    }
}

// Avisar antes de fechar a aba com envio em andamento.
function beforeUnload(event: BeforeUnloadEvent) {
    if (items.some((i) => i.state === 'uploading' || i.state === 'queued')) {
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));
</script>

<template>
    <div
        v-if="items.length > 0"
        class="fixed right-4 bottom-4 z-40 w-[min(26rem,calc(100vw-2rem))] overflow-hidden rounded-xl border bg-popover shadow-lg"
    >
        <div class="flex items-center justify-between border-b px-4 py-2.5">
            <span class="text-sm font-medium">{{ title }}</span>
            <div class="flex items-center gap-1">
                <Button
                    v-if="active === 0"
                    variant="ghost"
                    size="sm"
                    class="h-7 text-xs"
                    @click="clearFinished"
                    >Limpar</Button
                >
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-7"
                    :aria-label="collapsed ? 'Expandir' : 'Recolher'"
                    @click="collapsed = !collapsed"
                >
                    <ChevronUp v-if="collapsed" class="size-4" />
                    <ChevronDown v-else class="size-4" />
                </Button>
            </div>
        </div>

        <ul v-show="!collapsed" class="max-h-80 divide-y overflow-y-auto">
            <li v-for="item in items" :key="item.key" class="px-4 py-2.5">
                <div class="flex items-center gap-3">
                    <Loader2
                        v-if="
                            ['uploading', 'processing', 'queued'].includes(
                                item.state,
                            )
                        "
                        class="size-4 shrink-0 animate-spin text-muted-foreground"
                    />
                    <CheckCircle2
                        v-else-if="item.state === 'done'"
                        class="size-4 shrink-0 text-emerald-600"
                    />
                    <CircleAlert
                        v-else
                        class="size-4 shrink-0 text-destructive"
                    />

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm">{{ item.name }}</p>
                        <p
                            class="truncate text-xs"
                            :class="
                                item.state === 'error'
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            :title="label(item)"
                        >
                            {{ label(item) }}
                        </p>
                    </div>

                    <Button
                        v-if="
                            item.state === 'queued' ||
                            item.state === 'uploading'
                        "
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        aria-label="Cancelar envio"
                        @click="cancel(item)"
                    >
                        <X class="size-4" />
                    </Button>
                </div>

                <div
                    v-if="
                        item.state === 'uploading' ||
                        item.state === 'processing'
                    "
                    class="mt-2 h-1 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        class="h-full bg-brand transition-[width]"
                        :class="
                            item.state === 'processing' ? 'animate-pulse' : ''
                        "
                        :style="{
                            width: `${item.state === 'processing' ? 100 : percent(item.sent, item.size)}%`,
                        }"
                    />
                </div>
            </li>
        </ul>
    </div>
</template>
