<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Três discos empilhados: várias contas formando um só espaço. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    >
        <path d="M16 3c6.6 0 12 2.2 12 5s-5.4 5-12 5S4 10.8 4 8s5.4-5 12-5Z" />
        <path
            d="M4 12.6c2 2.1 6.6 3.4 12 3.4s10-1.3 12-3.4V16c0 2.8-5.4 5-12 5S4 18.8 4 16v-3.4Z"
            opacity=".75"
        />
        <path
            d="M4 20.6c2 2.1 6.6 3.4 12 3.4s10-1.3 12-3.4V24c0 2.8-5.4 5-12 5S4 26.8 4 24v-3.4Z"
            opacity=".5"
        />
    </svg>
</template>
