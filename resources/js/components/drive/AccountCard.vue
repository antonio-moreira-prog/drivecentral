<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Check,
    KeyRound,
    MoreHorizontal,
    Pencil,
    RefreshCw,
    Unplug,
} from '@lucide/vue';
import { ref } from 'vue';
import UsageBar from '@/components/drive/UsageBar.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatBytes, relativeTime } from '@/lib/format';
import { destroy, refresh, update } from '@/routes/accounts';
import type { GoogleAccount } from '@/types/drive';

const props = defineProps<{ account: GoogleAccount; compact?: boolean }>();
const emit = defineEmits<{ reconnect: [account: GoogleAccount] }>();

const refreshing = ref(false);

function doRefresh() {
    refreshing.value = true;
    router.post(
        refresh.url(props.account.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => (refreshing.value = false),
        },
    );
}

function rename() {
    const label = window.prompt(
        'Nome desta conta no Drive Central:',
        props.account.label,
    );

    if (label && label.trim() !== '' && label !== props.account.label) {
        router.patch(
            update.url(props.account.id),
            { label },
            { preserveScroll: true },
        );
    }
}

function disconnect() {
    const ok = window.confirm(
        `Desconectar "${props.account.label}" deste computador?\n\n` +
            'A autorização local será apagada. Para revogar também no Google, acesse ' +
            'myaccount.google.com/permissions.',
    );

    if (ok) {
        router.delete(destroy.url(props.account.id), { preserveScroll: true });
    }
}
</script>

<template>
    <div
        class="rounded-xl border bg-card p-4"
        :class="account.status === 'error' ? 'border-destructive/40' : ''"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span
                        class="inline-flex size-5 shrink-0 items-center justify-center rounded-full"
                        :class="
                            account.status === 'connected'
                                ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                : 'bg-destructive/15 text-destructive'
                        "
                        :title="
                            account.status === 'connected'
                                ? 'Conectada'
                                : 'Com problema'
                        "
                    >
                        <Check
                            v-if="account.status === 'connected'"
                            class="size-3"
                        />
                        <AlertTriangle v-else class="size-3" />
                    </span>
                    <h3 class="truncate font-medium">{{ account.label }}</h3>
                </div>
                <p class="mt-0.5 truncate pl-7 text-xs text-muted-foreground">
                    {{ account.email ?? account.remote_name }}
                    <span v-if="account.client_kind === 'custom'">
                        · client próprio</span
                    >
                </p>
            </div>

            <DropdownMenu v-if="!compact">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        aria-label="Ações da conta"
                    >
                        <MoreHorizontal class="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="doRefresh"
                        ><RefreshCw class="mr-2 size-4" /> Atualizar
                        espaço</DropdownMenuItem
                    >
                    <DropdownMenuItem @select="emit('reconnect', account)"
                        ><KeyRound class="mr-2 size-4" />
                        Reconectar</DropdownMenuItem
                    >
                    <DropdownMenuItem @select="rename"
                        ><Pencil class="mr-2 size-4" />
                        Renomear</DropdownMenuItem
                    >
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        class="text-destructive"
                        @select="disconnect"
                    >
                        <Unplug class="mr-2 size-4" /> Desconectar
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <div class="mt-4 space-y-2">
            <UsageBar
                :total="account.quota_total"
                :used="account.quota_used"
                :stored="account.stored"
            />
            <div
                class="flex items-baseline justify-between text-sm tabular-nums"
            >
                <span>
                    <span class="font-medium">{{
                        formatBytes(account.quota_free)
                    }}</span>
                    <span class="text-muted-foreground"> livres</span>
                </span>
                <span class="text-muted-foreground"
                    >de {{ formatBytes(account.quota_total) }}</span
                >
            </div>
            <div
                v-if="!compact"
                class="grid grid-cols-2 gap-x-4 gap-y-1 pt-1 text-xs text-muted-foreground tabular-nums"
            >
                <span>Drive Central: {{ formatBytes(account.stored) }}</span>
                <span class="text-right"
                    >{{ account.files_count }} arquivo(s)</span
                >
                <span>Em envio: {{ formatBytes(account.reserved) }}</span>
                <span class="text-right"
                    >Verificado
                    {{ relativeTime(account.quota_checked_at) }}</span
                >
            </div>
        </div>

        <div
            v-if="account.status === 'error' && account.last_error"
            class="mt-3 rounded-md bg-destructive/10 p-2.5 text-xs text-destructive"
        >
            {{ account.last_error }}
        </div>

        <div
            v-if="!compact && account.status === 'error'"
            class="mt-3 grid grid-cols-2 gap-2"
        >
            <Button size="sm" @click="emit('reconnect', account)">
                <KeyRound class="size-4" /> Reconectar
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="refreshing"
                @click="doRefresh"
            >
                <RefreshCw
                    class="size-4"
                    :class="refreshing ? 'animate-spin' : ''"
                />
                Tentar novamente
            </Button>
        </div>
    </div>
</template>
