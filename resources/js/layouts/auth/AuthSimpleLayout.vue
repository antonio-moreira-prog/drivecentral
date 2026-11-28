<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { login } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8 border-t-2 border-t-primary pt-7">
                <div class="flex flex-col gap-4">
                    <Link
                        :href="login()"
                        class="flex items-center gap-2 font-medium"
                    >
                        <AppLogoIcon class="size-8 fill-current text-primary" />
                        <span class="display text-base">Drive Central</span>
                        <span class="sr-only">{{ title }}</span>
                    </Link>
                    <div class="space-y-2">
                        <p class="eyebrow">Acesso local</p>
                        <h1 class="display text-2xl">{{ title }}</h1>
                        <p class="text-sm text-text-secondary">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
