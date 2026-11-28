<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CheckCircle2, CircleAlert, ExternalLink, Loader2 } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { HttpError, request } from '@/lib/http';
import { connect, reconnect as reconnectRoute } from '@/routes/accounts';
import {
    cancel as cancelRoute,
    status as statusRoute,
} from '@/routes/accounts/connect';
import type { OAuthSessionState } from '@/types/drive';

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    resume?: OAuthSessionState | null;
    /** Conta existente a reautorizar (mesmo remote, arquivos preservados). */
    reconnect?: { id: number; label: string; email: string | null } | null;
}>();

type Step = 'intro' | 'starting' | 'waiting' | 'verifying' | 'done' | 'failed';

const step = ref<Step>('intro');
const label = ref('');
const session = ref<OAuthSessionState | null>(null);
const error = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;
let popup: Window | null = null;

// Única URL que aceitamos abrir: o servidor local do Rclone.
const SAFE_AUTH_URL =
    /^http:\/\/127\.0\.0\.1:53682\/auth\?state=[A-Za-z0-9_-]+$/;

function stopPolling() {
    if (timer) clearTimeout(timer);
    timer = null;
}

function apply(state: OAuthSessionState) {
    session.value = state;

    switch (state.status) {
        case 'starting':
            step.value = 'starting';
            break;
        case 'waiting_user':
            step.value = 'waiting';

            if (
                state.auth_url &&
                SAFE_AUTH_URL.test(state.auth_url) &&
                popup &&
                !popup.closed
            ) {
                try {
                    if (popup.location.href === 'about:blank')
                        popup.location.href = state.auth_url;
                } catch {
                    // a janela já navegou para o Google (outra origem)
                }
            }
            break;
        case 'verifying':
            step.value = 'verifying';
            break;
        case 'completed':
            step.value = 'done';
            stopPolling();
            router.reload({ only: ['accounts', 'activeSession'] });
            break;
        default:
            step.value = 'failed';
            error.value = state.error ?? 'Não foi possível conectar a conta.';
            stopPolling();
            popup?.close();
    }
}

async function poll() {
    if (!session.value) return;

    try {
        apply(
            await request<OAuthSessionState>(
                'GET',
                statusRoute.url(session.value.id),
            ),
        );
    } catch {
        // mantém tentando
    }

    if (['starting', 'waiting', 'verifying'].includes(step.value)) {
        timer = setTimeout(poll, 1500);
    }
}

async function start() {
    error.value = null;
    step.value = 'starting';

    // Abre a janela já no clique (evita bloqueio de pop-up) e a direciona
    // quando o Rclone gerar o link de autorização.
    popup = window.open('about:blank', 'drivecentral-google-auth');

    try {
        apply(
            props.reconnect
                ? await request<OAuthSessionState>(
                      'POST',
                      reconnectRoute.url(props.reconnect.id),
                  )
                : await request<OAuthSessionState>('POST', connect.url(), {
                      label: label.value || null,
                  }),
        );
        timer = setTimeout(poll, 1000);
    } catch (e) {
        popup?.close();
        step.value = 'failed';
        error.value =
            e instanceof HttpError
                ? e.message
                : 'Não foi possível iniciar a conexão.';
    }
}

function openAuthPage() {
    const url = session.value?.auth_url;

    if (url && SAFE_AUTH_URL.test(url)) {
        popup = window.open(url, 'drivecentral-google-auth');
    }
}

async function cancelFlow() {
    stopPolling();

    if (
        session.value &&
        ['starting', 'waiting', 'verifying'].includes(step.value)
    ) {
        await request('POST', cancelRoute.url(session.value.id)).catch(
            () => undefined,
        );
    }

    popup?.close();
    open.value = false;
}

watch(open, (isOpen) => {
    if (isOpen) {
        step.value = 'intro';
        label.value = '';
        error.value = null;
        session.value = null;

        if (props.resume) {
            apply(props.resume);
            timer = setTimeout(poll, 500);
        }
    } else {
        stopPolling();
    }
});

onBeforeUnmount(stopPolling);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg" @interact-outside.prevent>
            <DialogHeader>
                <DialogTitle>{{
                    reconnect
                        ? `Reconectar "${reconnect.label}"`
                        : 'Conectar conta Google'
                }}</DialogTitle>
                <DialogDescription>
                    A autorização é feita pelo Rclone diretamente com o Google.
                    Sua senha do Google nunca passa pelo Drive Central.
                </DialogDescription>
            </DialogHeader>

            <div v-if="step === 'intro'" class="space-y-4 text-sm">
                <p
                    v-if="reconnect"
                    class="rounded-md border border-accent-strong/30 bg-accent-soft/12 p-3 text-xs"
                >
                    No Google, escolha
                    <strong>a mesma conta</strong
                    ><template v-if="reconnect.email">
                        ({{ reconnect.email }})</template
                    >. O Drive Central confere a identidade antes de aceitar: se
                    outra conta for autorizada, nada é alterado. Seus arquivos
                    continuam onde estão.
                </p>
                <ol class="list-decimal space-y-1.5 pl-5 text-muted-foreground">
                    <li>Uma janela do Google vai abrir.</li>
                    <li>Escolha a conta e confira as permissões pedidas.</li>
                    <li>
                        Clique em <strong>Permitir</strong>. Volte para esta
                        tela.
                    </li>
                </ol>
                <p
                    class="rounded-md bg-muted/60 p-3 text-xs text-muted-foreground"
                >
                    Permissão pedida: acesso
                    <strong
                        >somente aos arquivos criados pelo Drive Central</strong
                    >
                    (escopo <code>drive.file</code>). Seus outros arquivos do
                    Google Drive continuam invisíveis para o aplicativo.
                </p>
                <div v-if="!reconnect" class="grid gap-2">
                    <Label for="account-label"
                        >Apelido da conta (opcional)</Label
                    >
                    <Input
                        id="account-label"
                        v-model="label"
                        maxlength="120"
                        placeholder="Ex.: Pessoal, Trabalho"
                    />
                </div>
            </div>

            <div
                v-else-if="step === 'starting'"
                class="flex items-center gap-3 py-6 text-sm text-muted-foreground"
            >
                <Loader2 class="size-5 animate-spin" /> Preparando a
                autorização…
            </div>

            <div v-else-if="step === 'waiting'" class="space-y-4 py-2 text-sm">
                <div class="flex items-center gap-3">
                    <Loader2 class="size-5 animate-spin text-brand" />
                    <span>Aguardando você autorizar no Google…</span>
                </div>
                <p class="text-muted-foreground">
                    Se a janela não abriu (ou foi fechada), use o botão abaixo.
                    O link vale apenas para esta conexão.
                </p>
                <Button variant="outline" class="w-full" @click="openAuthPage">
                    <ExternalLink class="size-4" /> Abrir página de autorização
                    do Google
                </Button>
            </div>

            <div
                v-else-if="step === 'verifying'"
                class="flex items-center gap-3 py-6 text-sm text-muted-foreground"
            >
                <Loader2 class="size-5 animate-spin" /> Autorização recebida.
                Verificando acesso e espaço da conta…
            </div>

            <div
                v-else-if="step === 'done'"
                class="flex items-start gap-3 py-4 text-sm"
            >
                <CheckCircle2 class="size-5 shrink-0 text-primary" />
                <span>{{
                    reconnect
                        ? 'Conta reconectada e verificada. Os arquivos voltaram a ficar acessíveis.'
                        : 'Conta conectada e verificada. O espaço disponível já aparece no painel.'
                }}</span>
            </div>

            <div
                v-else
                class="flex items-start gap-3 rounded-md bg-destructive/10 p-3 text-sm text-destructive"
            >
                <CircleAlert class="size-5 shrink-0" />
                <span>{{ error }}</span>
            </div>

            <DialogFooter>
                <template v-if="step === 'intro'">
                    <Button variant="ghost" @click="open = false"
                        >Cancelar</Button
                    >
                    <Button @click="start">Continuar para o Google</Button>
                </template>
                <template v-else-if="step === 'done' || step === 'failed'">
                    <Button
                        v-if="step === 'failed'"
                        variant="ghost"
                        @click="step = 'intro'"
                        >Tentar novamente</Button
                    >
                    <Button @click="open = false">Fechar</Button>
                </template>
                <Button v-else variant="ghost" @click="cancelFlow"
                    >Cancelar conexão</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
