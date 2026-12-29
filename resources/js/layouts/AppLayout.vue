<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import EmployeeLayout from '@/layouts/EmployeeLayout.vue';
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

const page = usePage();
const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();
</script>

<template>
    <EmployeeLayout
        v-if="
            page.component.startsWith('settings/') && !page.props.auth.isAdmin
        "
        ><slot
    /></EmployeeLayout>
    <AppLayout v-else :breadcrumbs="breadcrumbs">
        <slot />
    </AppLayout>
</template>
