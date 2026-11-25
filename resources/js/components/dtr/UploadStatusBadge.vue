<script setup lang="ts">
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import type { ReviewStatus, UploadStatus } from '@/types/dtr';

defineProps<{
    status: UploadStatus | ReviewStatus | null | undefined;
    label?: string;
}>();

const tones: Record<UploadStatus | ReviewStatus, BadgeTone> = {
    awaiting_upload: 'gray',
    uploading: 'blue',
    uploaded: 'green',
    failed: 'red',
    pending_review: 'yellow',
    verified: 'green',
    flagged: 'red',
};

const labels: Record<UploadStatus | ReviewStatus, string> = {
    awaiting_upload: 'Awaiting Upload',
    uploading: 'Uploading',
    uploaded: 'Uploaded',
    failed: 'Failed',
    pending_review: 'Pending Review',
    verified: 'Verified',
    flagged: 'Flagged',
};
</script>

<template>
    <StatusBadge
        v-if="status"
        :tone="tones[status]"
        :label="label ?? labels[status]"
    />
    <StatusBadge v-else tone="gray" label="No photo" :dot="false" />
</template>
