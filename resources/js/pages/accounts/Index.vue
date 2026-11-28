<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ChevronDown, Plus } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import AccountCard from '@/components/drive/AccountCard.vue';
import ConnectAccountDialog from '@/components/drive/ConnectAccountDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { client, index } from '@/routes/accounts';
import type { GoogleAccount, OAuthSessionState } from '@/types/drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Contas Google', href: index() }] },
});

const props = defineProps<{
    accounts: GoogleAccount[];
    activeSession: OAuthSessionState | null;
    customClient: { configured: boolean; client_id: string | null };
    maxAccounts: number;
}>();

const dialogOpen = ref(false);
const reconnectTarget = ref<GoogleAccount | null>(null);

function openConnect() {
    reconnectTarget.value = null;
    dialogOpen.value = true;
}

function openReconnect(account: GoogleAccount) {
    reconnectTarget.value = account;
    dialogOpen.value = true;
}

// Se uma conexão estava em andamento (ex.: página recarregada), retoma o diálogo.
onMounted(() => {
    if (props.activeSession) dialogOpen.value = true;
});
</script>

<template>
    <Head title="Contas Google" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Contas Google</h1>
                <p class="text-sm text-muted-foreground">
                    Cada conta é independente. Novos arquivos vão para a conta
                    com mais espaço livre.
                </p>
            </div>
            <Button
                :disabled="accounts.length >= maxAccounts"
                @click="openConnect"
            >
                <Plus class="size-4" /> Adicionar conta Google
            </Button>
        </div>

        <div
            v-if="accounts.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Nenhuma conta conectada ainda.
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <AccountCard
                v-for="account in accounts"
                :key="account.id"
                :account="account"
                @reconnect="openReconnect"
            />
        </div>

        <Collapsible class="rounded-xl border">
            <CollapsibleTrigger
                class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-medium"
            >
                Avançado: usar meu próprio Client OAuth do Google
                <ChevronDown class="size-4 text-muted-foreground" />
            </CollapsibleTrigger>
            <CollapsibleContent class="space-y-4 border-t px-4 py-4 text-sm">
                <div class="space-y-2 text-muted-foreground">
                    <p>
                        Sem configuração, o Rclone usa o client OAuth padrão
                        dele, que é compartilhado por muitos usuários e tem
                        limites de uso mais baixos. Para uso contínuo,
                        recomendamos criar o seu no Google Cloud (tipo
                        <strong>App para computador</strong>, API do Google
                        Drive ativada).
                    </p>
                    <p>
                        <strong>Importante:</strong> publique a tela de
                        consentimento como <strong>Em produção</strong>. No modo
                        <em>Teste</em>, o Google expira a autorização em 7 dias.
                        O escopo usado (<code>drive.file</code>) não exige
                        verificação do Google.
                    </p>
                    <p>
                        Não troque o client depois de enviar arquivos: com
                        <code>drive.file</code>, cada client só enxerga os
                        arquivos que ele mesmo criou. O passo a passo está no
                        guia de instalação.
                    </p>
                </div>

                <Form
                    v-bind="client.form()"
                    class="grid gap-4 sm:max-w-xl"
                    v-slot="{ errors, processing }"
                    :options="{ preserveScroll: true }"
                >
                    <div class="grid gap-2">
                        <Label for="client_id">Client ID</Label>
                        <Input
                            id="client_id"
                            name="client_id"
                            :default-value="customClient.client_id ?? ''"
                            placeholder="000000000000-xxxx.apps.googleusercontent.com"
                            autocomplete="off"
                        />
                        <InputError :message="errors.client_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="client_secret">Client secret</Label>
                        <Input
                            id="client_secret"
                            name="client_secret"
                            type="password"
                            :placeholder="
                                customClient.configured
                                    ? '•••••••• (salvo)'
                                    : ''
                            "
                            autocomplete="off"
                        />
                        <InputError :message="errors.client_secret" />
                    </div>
                    <div class="flex gap-2">
                        <Button
                            type="submit"
                            variant="secondary"
                            :disabled="processing"
                            >Salvar client</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Para voltar ao client padrão, apague o Client ID e
                        salve. O segredo fica criptografado no banco local.
                    </p>
                </Form>
            </CollapsibleContent>
        </Collapsible>

        <ConnectAccountDialog
            v-model:open="dialogOpen"
            :resume="activeSession"
            :reconnect="reconnectTarget"
        />
    </div>
</template>
