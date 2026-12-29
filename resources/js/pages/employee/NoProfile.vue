<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { logout } from '@/routes';
import { Button } from '@/components/ui/button';
</script>

<template>
    <Head title="No employee profile" />

    <div
        class="mx-auto flex max-w-md flex-1 flex-col justify-center gap-4 rounded-xl border bg-card p-5 sm:p-6"
    >
        <h1 class="text-lg font-semibold">Attendance unavailable</h1>
        <p class="text-sm text-muted-foreground">
            Your account needs an active employee record before you can record
            attendance. Ask HR to check your sign-in email and workplace
            assignment.
        </p>
        <Button as-child variant="outline"
            ><Link :href="logout()" as="button">Sign out</Link></Button
        >
    </div>
</template>
