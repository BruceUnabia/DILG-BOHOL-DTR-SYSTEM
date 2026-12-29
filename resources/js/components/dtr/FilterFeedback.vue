<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';

defineProps<{ busy: boolean; error: string; retryable?: boolean }>();
defineEmits<{ retry: [] }>();
</script>

<template>
    <div
        role="status"
        aria-atomic="true"
        class="col-span-full flex flex-wrap items-center gap-2 text-sm font-normal empty:hidden"
    >
        <span v-if="error" class="text-destructive">{{ error }}</span>
        <template v-else-if="busy">
            <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
            Updating results…
        </template>
        <button
            v-if="retryable"
            type="button"
            class="min-h-11 font-medium underline underline-offset-4"
            @click="$emit('retry')"
        >
            Retry filters
        </button>
    </div>
</template>
