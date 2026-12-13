<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginationLink } from '@/types/dtr';

defineProps<{
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
}>();

function cleanLabel(label: string): string {
    return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
    <div
        v-if="total > 0"
        class="flex flex-col items-center justify-between gap-3 text-sm text-muted-foreground sm:flex-row"
    >
        <p>Showing {{ from }}–{{ to }} of {{ total }}</p>
        <nav
            v-if="links.length > 3"
            aria-label="Pagination"
            class="flex flex-wrap gap-1"
        >
            <template v-for="link in links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    :aria-current="link.active ? 'page' : undefined"
                    preserve-scroll
                    class="inline-grid min-h-11 min-w-11 place-items-center rounded-md border px-2.5 py-1 text-center"
                    :class="
                        link.active
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-accent'
                    "
                    >{{ cleanLabel(link.label) }}</Link
                >
                <span
                    v-else
                    class="inline-grid min-h-11 min-w-11 place-items-center rounded-md border bg-muted px-2.5 py-1 text-center"
                    >{{ cleanLabel(link.label) }}</span
                >
            </template>
        </nav>
    </div>
</template>
