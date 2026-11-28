<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CircleAlert, CloudUpload, Plus } from '@lucide/vue';
import { computed } from 'vue';
import AccountCard from '@/components/drive/AccountCard.vue';
import UsageBar from '@/components/drive/UsageBar.vue';
import { Button } from '@/components/ui/button';
import { formatBytes, formatDate } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as accountsIndex } from '@/routes/accounts';
import { index as filesIndex } from '@/routes/files';
import type { DriveFile, GoogleAccount, StorageSummary } from '@/types/drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Painel', href: dashboard() }] },
});

const props = defineProps<{
    summary: StorageSummary;
    accounts: GoogleAccount[];
    recent: DriveFile[];
}>();

const usedByOthers = computed(() =>
    Math.max(0, props.summary.used - props.summary.stored),
);
</script>

<template>
    <Head title="Painel" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-9 px-4 py-8 md:px-8">
        <!-- Sem contas: orientar o primeiro passo -->
        <section
            v-if="summary.accounts === 0"
            class="panel border-t-2 border-t-primary p-8 text-center"
        >
            <p class="eyebrow">Primeiro passo</p>
            <h2 class="display mt-2 text-2xl">
                Conecte sua primeira conta Google
            </h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted-foreground">
                O Drive Central soma o espaço de várias contas Google Drive e
                distribui seus arquivos automaticamente entre elas.
            </p>
            <Button as-child class="mt-5">
                <Link :href="accountsIndex()"
                    ><Plus class="size-4" /> Adicionar conta Google</Link
                >
            </Button>
        </section>

        <section v-else class="panel border-t-2 border-t-primary p-6 md:p-8">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="eyebrow">Espaço livre somado</p>
                    <p class="display mt-2 text-4xl tabular-nums md:text-5xl">
                        {{ formatBytes(summary.free) }}
                    </p>
                    <p class="mt-2 text-sm text-text-secondary tabular-nums">
                        de {{ formatBytes(summary.total) }} em
                        {{ summary.accounts }} conta(s)
                    </p>
                </div>
                <Button as-child>
                    <Link :href="filesIndex()"
                        ><CloudUpload class="size-4" /> Enviar arquivos</Link
                    >
                </Button>
            </div>

            <div class="mt-5">
                <UsageBar
                    :total="summary.total"
                    :used="summary.used"
                    :stored="summary.stored"
                />
            </div>

            <dl
                class="hairline mt-6 grid grid-cols-2 gap-4 pt-5 text-sm sm:grid-cols-4"
            >
                <div>
                    <dt class="flex items-center gap-1.5 text-text-secondary">
                        <span class="size-2 rounded-full bg-primary" /> Drive
                        Central
                    </dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        {{ formatBytes(summary.stored) }}
                    </dd>
                </div>
                <div>
                    <dt class="flex items-center gap-1.5 text-muted-foreground">
                        <span class="size-2 rounded-full bg-foreground/25" />
                        Outros usos do Google
                    </dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        {{ formatBytes(usedByOthers) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Arquivos</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        {{ summary.files }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Contas conectadas</dt>
                    <dd class="mt-0.5 font-medium tabular-nums">
                        {{ summary.connected }} / {{ summary.accounts }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="summary.failed > 0"
                class="mt-4 flex items-center gap-2 text-sm text-destructive"
            >
                <CircleAlert class="size-4" />
                {{ summary.failed }} envio(s) falharam.
                <Link :href="filesIndex()" class="underline underline-offset-4"
                    >Ver arquivos</Link
                >
            </p>
        </section>

        <section v-if="accounts.length > 0">
            <div class="hairline mb-4 flex items-center justify-between pt-4">
                <h2 class="display text-xl">Contas Google</h2>
                <Link
                    :href="accountsIndex()"
                    class="flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    Gerenciar <ArrowRight class="size-3.5" />
                </Link>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <AccountCard
                    v-for="account in accounts"
                    :key="account.id"
                    :account="account"
                    compact
                />
            </div>
        </section>

        <section v-if="recent.length > 0">
            <h2 class="display mb-4 border-t border-border pt-4 text-xl">
                Enviados recentemente
            </h2>
            <div class="panel overflow-hidden">
                <table class="w-full text-sm">
                    <tbody class="divide-y">
                        <tr
                            v-for="file in recent"
                            :key="file.id"
                            class="bg-card"
                        >
                            <td
                                class="max-w-0 truncate px-4 py-2.5 font-medium"
                            >
                                {{ file.name }}
                            </td>
                            <td
                                class="hidden px-4 py-2.5 text-muted-foreground sm:table-cell"
                            >
                                {{ file.account?.label ?? '—' }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ formatBytes(file.size) }}
                            </td>
                            <td
                                class="hidden px-4 py-2.5 text-right text-muted-foreground md:table-cell"
                            >
                                {{
                                    file.status === 'available'
                                        ? formatDate(file.uploaded_at)
                                        : file.status_label
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
