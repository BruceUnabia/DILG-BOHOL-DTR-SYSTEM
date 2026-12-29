<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { provideNotifications } from '@/composables/useNotifications';
import type { BreadcrumbItem } from '@/types';

provideNotifications();
const sidebarOpen = usePage().props.sidebarOpen;

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <SidebarProvider :default-open="sidebarOpen">
        <a href="#main-content" class="dtr-skip-link">Skip to content</a>
        <AppSidebar />
        <SidebarInset
            id="main-content"
            tabindex="-1"
            class="dtr-workspace min-w-0 overflow-x-clip"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </SidebarInset>
        <Toaster />
    </SidebarProvider>
</template>
