<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginationLink } from '@/types/dtr';

defineProps<{
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
    compact?: boolean;
    preserveDraft?: boolean;
}>();

function scrollToHistory() {
    document.getElementById('request-history')?.scrollIntoView();
}

function cleanLabel(label: string): string {
    return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
    <div
        v-if="total > 0"
        class="flex flex-col items-center justify-between gap-3 text-sm text-muted-foreground"
        :class="{ 'sm:flex-row': !compact }"
    >
        <p>Showing {{ from }}–{{ to }} of {{ total }}</p>
        <nav
            v-if="links.length > 3"
            aria-label="Pagination"
            class="flex flex-wrap justify-center gap-1"
            :class="
                compact
                    ? '[&>:not(:first-child):not(:last-child)]:hidden'
                    : 'max-sm:[&>:not(:first-child):not(:last-child)]:hidden'
            "
        >
            <template v-for="(link, position) in links" :key="position">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    :preserve-state="preserveDraft"
                    :preserve-scroll="preserveDraft"
                    @success="preserveDraft && scrollToHistory()"
                    :aria-current="link.active ? 'page' : undefined"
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
