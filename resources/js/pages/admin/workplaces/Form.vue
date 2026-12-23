<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import WorkplaceEditor from '@/components/dtr/WorkplaceEditor.vue';
import { index } from '@/routes/admin/workplaces';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Workplaces', href: index() }] },
});

defineProps<{
    maxRadius: number;
    defaults: { geofence_radius_meters: number };
}>();
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="New workplace" />
        <h1 class="text-xl font-semibold tracking-tight">New workplace</h1>
        <WorkplaceEditor
            :max-radius="maxRadius"
            :default-radius="defaults.geofence_radius_meters"
        />
    </div>
</template>
