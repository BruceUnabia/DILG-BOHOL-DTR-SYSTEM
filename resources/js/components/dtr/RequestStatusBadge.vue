<script setup lang="ts">
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import type { RequestStatus } from '@/types/dtr';

defineProps<{ status: RequestStatus }>();

const tones: Record<RequestStatus, BadgeTone> = {
    pending: 'yellow',
    endorsed: 'yellow',
    returned: 'yellow',
    approved: 'green',
    rejected: 'red',
};
</script>

<template>
    <StatusBadge
        :tone="tones[status]"
        :label="status.charAt(0).toUpperCase() + status.slice(1)"
    />
</template>
