<script setup lang="ts">
import { Download, Printer } from '@lucide/vue';
import { Button } from '@/components/ui/button';

defineProps<{ name: string; downloadUrl: string; printUrl: string }>();
</script>

<template>
    <div
        role="group"
        :aria-label="`Daily time record for ${name}`"
        class="flex flex-wrap gap-2"
    >
        <Button as-child>
            <a :href="downloadUrl"><Download /> Download</a>
        </Button>
        <Button as-child variant="outline">
            <a :href="printUrl" target="_blank" rel="noopener"
                ><Printer /> Print<span class="sr-only">
                    (opens in a new tab)</span
                ></a
            >
        </Button>
    </div>
</template>
