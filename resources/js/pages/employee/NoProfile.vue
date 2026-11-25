<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
</script>

<template>
    <Head title="No employee profile" />

    <div class="mx-auto flex max-w-md flex-1 flex-col justify-center gap-2 p-6">
        <h1 class="text-lg font-semibold">No employee profile</h1>
        <p class="text-sm text-muted-foreground">
            Your account is not linked to an active employee record, so
            attendance cannot be recorded. Please contact your administrator.
        </p>
    </div>
</template>
