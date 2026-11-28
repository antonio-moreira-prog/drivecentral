<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/setup';

defineOptions({
    layout: {
        title: 'Bem-vindo ao Drive Central',
        description:
            'Crie o administrador deste computador. Não existe senha padrão.',
    },
});

defineProps<{
    passwordRules: string;
}>();
</script>

<template>
    <Head title="Configuração inicial" />

    <Form
        v-bind="store.form()"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="name">Seu nome</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    v-focus
                    autocomplete="name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">E-mail (usado para entrar)</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Senha</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    :passwordrules="passwordRules"
                />
                <p class="text-xs text-muted-foreground">
                    Mínimo de 10 caracteres, com letras e números.
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirme a senha</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                />
            </div>

            <Button type="submit" class="mt-2 w-full" :disabled="processing">
                <Spinner v-if="processing" />
                Criar administrador
            </Button>
        </div>

        <div
            class="flex gap-3 rounded-md border bg-muted/40 p-3 text-xs text-muted-foreground"
        >
            <ShieldCheck class="mt-0.5 size-4 shrink-0" />
            <p>
                O Drive Central roda somente neste computador (127.0.0.1). Sua
                senha é guardada com hash e nenhuma informação é enviada a
                servidores do Drive Central.
            </p>
        </div>
    </Form>
</template>
