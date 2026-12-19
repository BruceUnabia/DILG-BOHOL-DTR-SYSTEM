<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';

defineProps<{ url: string }>();
const failed = ref(false);
const loading = ref(true);
const attempt = ref(0);

function retry(): void {
    attempt.value++;
    failed.value = false;
    loading.value = true;
}
</script>

<template>
    <div class="rounded-lg bg-muted/50 p-2 text-center text-sm">
        <div v-if="failed" role="alert" class="space-y-2 py-4">
            <p>Photo unavailable. Try again or ask HR to check storage.</p>
            <Button type="button" variant="outline" size="sm" @click="retry"
                >Retry photo</Button
            >
        </div>
        <a
            v-else
            :href="url"
            target="_blank"
            rel="noopener noreferrer"
            class="block space-y-2"
        >
            <span v-if="loading" role="status" class="block animate-pulse py-8"
                >Loading photo…</span
            >
            <img
                :key="attempt"
                :src="url"
                alt="Watermarked attendance photo"
                class="mx-auto max-h-[32rem] w-full rounded-lg object-contain"
                @load="loading = false"
                @error="failed = true"
            />
            <span v-if="!loading" class="text-primary underline"
                >Open full size in a new tab</span
            >
        </a>
    </div>
</template>
