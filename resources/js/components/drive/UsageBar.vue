<script setup lang="ts">
import { computed } from 'vue';
import { percent } from '@/lib/format';

/**
 * Barra de ocupação: arquivos do Drive Central | outros usos do Google | livre.
 */
const props = withDefaults(
    defineProps<{
        total: number | null;
        used: number | null;
        stored?: number;
        size?: 'sm' | 'md';
    }>(),
    { stored: 0, size: 'md' },
);

const storedPct = computed(() =>
    percent(Math.min(props.stored, props.used ?? 0), props.total),
);
const otherPct = computed(() =>
    Math.max(0, percent(props.used, props.total) - storedPct.value),
);
const critical = computed(() => percent(props.used, props.total) > 92);
</script>

<template>
    <div
        class="flex w-full overflow-hidden rounded-full bg-muted"
        :class="size === 'sm' ? 'h-1.5' : 'h-2.5'"
        role="progressbar"
        :aria-valuenow="Math.round(storedPct + otherPct)"
        aria-valuemin="0"
        aria-valuemax="100"
    >
        <div
            class="h-full bg-primary transition-[width]"
            :style="{ width: `${storedPct}%` }"
        />
        <div
            class="h-full transition-[width]"
            :class="critical ? 'bg-destructive/70' : 'bg-foreground/25'"
            :style="{ width: `${otherPct}%` }"
        />
    </div>
</template>
