<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';

defineProps<{ busy: boolean; error: string }>();
</script>

<template>
    <div
        role="status"
        class="col-span-full flex items-center gap-2 text-sm font-normal empty:hidden"
    >
        <span v-if="error" class="text-destructive">{{ error }}</span>
        <template v-else-if="busy">
            <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
            Updating results…
        </template>
    </div>
</template>
