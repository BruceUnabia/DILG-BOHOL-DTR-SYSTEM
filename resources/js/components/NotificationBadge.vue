<script setup lang="ts">
defineProps<{ count: number }>();
</script>

<template>
    <span
        v-if="count > 0"
        aria-hidden="true"
        class="pointer-events-none inline-flex h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] leading-none font-semibold whitespace-nowrap text-white tabular-nums"
    >
        {{ count > 99 ? '99+' : count }}
    </span>
</template>
