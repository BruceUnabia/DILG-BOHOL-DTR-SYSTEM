<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, KeyRound, Pencil } from '@lucide/vue';
import { ref } from 'vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { index as accessCodes } from '@/routes/admin/access-codes';
import { edit, index, qr, qrPreview } from '@/routes/admin/workplaces';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Workplaces', href: index() }] },
});

defineProps<{
    workplace: {
        id: number;
        name: string;
        address: string | null;
        is_active: boolean;
    };
}>();

const auth = usePage().props.auth;
const previewFailed = ref(false);
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-6">
        <Head :title="workplace.name" />

        <Link
            :href="index()"
            class="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"
        >
            <ArrowLeft class="size-4" /> Back to workplaces
        </Link>

        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold tracking-tight">
                        {{ workplace.name }}
                    </h1>
                    <StatusBadge
                        :tone="workplace.is_active ? 'green' : 'gray'"
                        :label="workplace.is_active ? 'Active' : 'Archived'"
                    />
                </div>
                <p
                    v-if="workplace.address"
                    class="text-sm text-muted-foreground"
                >
                    {{ workplace.address }}
                </p>
            </div>
            <Button v-if="auth.isHumanResources" variant="outline" as-child>
                <Link :href="edit(workplace.id)"
                    ><Pencil /> Edit workplace</Link
                >
            </Button>
        </header>

        <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,20rem)]">
            <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-6">
                <div class="space-y-1">
                    <h2 class="font-semibold">Workplace QR code</h2>
                    <p class="text-sm text-muted-foreground">
                        Print and post this permanent QR code where employees
                        clock in and out.
                    </p>
                    <p
                        v-if="!workplace.is_active"
                        role="status"
                        class="text-sm text-amber-700 dark:text-amber-300"
                    >
                        Activate this workplace before using its QR code for
                        attendance.
                    </p>
                </div>

                <div class="rounded-lg border bg-muted/40 p-4">
                    <p
                        v-if="previewFailed"
                        role="status"
                        class="px-2 py-8 text-center text-sm text-muted-foreground"
                    >
                        The preview could not load. You can still try
                        downloading the QR code.
                    </p>
                    <img
                        v-else
                        :src="qrPreview.url(workplace.id)"
                        :alt="'Attendance QR code for ' + workplace.name"
                        width="720"
                        height="720"
                        class="mx-auto aspect-square w-full max-w-72 rounded-md bg-white"
                        @error="previewFailed = true"
                    />
                </div>

                <div class="flex flex-wrap gap-2">
                    <Button as-child>
                        <a
                            :href="
                                qr.url({
                                    workplace: workplace.id,
                                    format: 'png',
                                })
                            "
                            ><Download /> Download QR PNG</a
                        >
                    </Button>
                    <Button variant="outline" as-child>
                        <a
                            :href="
                                qr.url({
                                    workplace: workplace.id,
                                    format: 'csv',
                                })
                            "
                            >Download scan URL CSV</a
                        >
                    </Button>
                </div>
            </section>

            <section
                class="space-y-3 self-start rounded-xl border bg-card p-4 sm:p-6"
            >
                <h2 class="flex items-center gap-2 font-semibold">
                    <KeyRound class="size-4 text-primary" /> One-time access
                    codes
                </h2>
                <p class="text-sm text-muted-foreground">
                    Employees who cannot scan can request a code from
                    Attendance. HR or their Cluster Head can approve one use.
                </p>
                <Button
                    v-if="auth.isHumanResources && workplace.is_active"
                    variant="outline"
                    as-child
                >
                    <Link
                        :href="
                            accessCodes({ query: { workplace: workplace.id } })
                        "
                        >Review requests</Link
                    >
                </Button>
            </section>
        </div>
    </div>
</template>
