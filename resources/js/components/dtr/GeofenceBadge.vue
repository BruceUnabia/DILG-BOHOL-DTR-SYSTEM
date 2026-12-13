<script setup lang="ts">
import type { GeofenceStatus } from '@/types/dtr';

defineProps<{ status: GeofenceStatus }>();

const indicators = {
    within: { label: 'Within', color: 'text-green-700 dark:text-green-400' },
    outside: { label: 'Outside', color: 'text-red-700 dark:text-red-300' },
    unverified: {
        label: 'Unverified',
        color: 'text-amber-800 dark:text-amber-400',
    },
} satisfies Record<GeofenceStatus, { label: string; color: string }>;
</script>

<template>
    <span
        class="inline-flex items-center gap-2.5 align-middle text-sm font-semibold"
        :class="indicators[status].color"
    >
        <span
            aria-hidden="true"
            class="relative grid size-3.5 shrink-0 place-items-center rounded-full border-2 border-current"
            :class="{ 'border-dashed': status === 'unverified' }"
        >
            <span
                v-if="status !== 'unverified'"
                class="size-1 rounded-full bg-current"
                :class="{ 'absolute -right-2': status === 'outside' }"
            />
        </span>
        {{ indicators[status].label }}
    </span>
</template>
