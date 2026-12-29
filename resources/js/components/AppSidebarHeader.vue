<script setup lang="ts">
import AccountActions from '@/components/AccountActions.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="dilg-masthead flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-3 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1 size-11 shrink-0 hover:bg-muted" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs
                    class="min-w-0 max-sm:hidden"
                    :breadcrumbs="breadcrumbs"
                />
                <span class="truncate text-sm font-medium sm:hidden">{{
                    breadcrumbs[breadcrumbs.length - 1].title
                }}</span>
            </template>
        </div>
        <AccountActions />
    </header>
</template>
