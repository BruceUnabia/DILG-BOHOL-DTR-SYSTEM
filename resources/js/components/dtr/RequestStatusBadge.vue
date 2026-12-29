<script setup lang="ts">
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import type { RequestStatus } from '@/types/dtr';

defineProps<{ status: RequestStatus | 'awaiting' }>();

const statuses = {
    awaiting: { label: 'Awaiting', tone: 'yellow' },
    pending: { label: 'Awaiting review', tone: 'yellow' },
    endorsed: { label: 'Endorsed', tone: 'blue' },
    returned: { label: 'Returned', tone: 'violet' },
    approved: { label: 'Approved', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
} satisfies Record<
    RequestStatus | 'awaiting',
    { label: string; tone: BadgeTone }
>;
</script>

<template>
    <StatusBadge v-bind="statuses[status]" />
</template>
