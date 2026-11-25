<script setup lang="ts">
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import type { GeofenceStatus } from '@/types/dtr';

defineProps<{ status: GeofenceStatus; simulated?: boolean }>();

const tones: Record<GeofenceStatus, BadgeTone> = {
    within: 'green',
    outside: 'red',
    unverified: 'yellow',
};
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1">
        <StatusBadge :tone="tones[status]" :label="status.toUpperCase()" />
        <StatusBadge
            v-if="simulated"
            tone="violet"
            label="SIMULATED"
            :dot="false"
        />
    </span>
</template>
