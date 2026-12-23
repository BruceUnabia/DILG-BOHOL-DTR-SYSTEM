<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, KeyRound, Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import WorkplaceEditor from '@/components/dtr/WorkplaceEditor.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { index as accessCodes } from '@/routes/admin/access-codes';
import { index, qr, qrPreview } from '@/routes/admin/workplaces';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Workplaces', href: index() }] },
});

const props = defineProps<{
    workplace: {
        id: number;
        name: string;
        address: string | null;
        is_active: boolean;
    };
    clusterHeads: string[];
    details: {
        latitude: number;
        longitude: number;
        geofence_radius_meters: number;
        max_gps_accuracy_meters: number;
        employees_count: number;
        attendance_records_count: number;
        maxRadius: number;
    } | null;
}>();

const editing = ref(false);
const site = computed(() =>
    props.details ? { ...props.workplace, ...props.details } : null,
);
const rows = computed(() => {
    const data = props.details;
    return [
        {
            label:
                props.clusterHeads.length > 1
                    ? 'Cluster Heads'
                    : 'Cluster Head',
            value: props.clusterHeads.join(', ') || 'Unassigned',
        },
        ...(data
            ? [
                  {
                      label: 'Assigned employees',
                      value: data.employees_count.toLocaleString(),
                  },
                  {
                      label: 'Attendance records',
                      value: data.attendance_records_count.toLocaleString(),
                  },
                  { label: 'Latitude', value: data.latitude },
                  { label: 'Longitude', value: data.longitude },
                  {
                      label: 'Geofence radius',
                      value: data.geofence_radius_meters + ' m',
                  },
                  {
                      label: 'GPS accuracy limit',
                      value: data.max_gps_accuracy_meters + ' m',
                  },
              ]
            : []),
    ];
});

const auth = usePage().props.auth;
const previewFailed = ref(false);
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-5 p-4 md:p-6">
        <Head :title="workplace.name" />

        <Link
            :href="index()"
            class="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"
        >
            <ArrowLeft class="size-4" /> Back to workplaces
        </Link>

        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 space-y-1 wrap-anywhere">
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
            <Button v-if="site && !editing" @click="editing = true"
                ><Pencil /> Edit details</Button
            >
        </header>

        <WorkplaceEditor
            v-if="editing && site"
            :key="site.id"
            :workplace="site"
            :max-radius="site.maxRadius"
            @saved="editing = false"
            @cancel="editing = false"
        />
        <div
            v-else
            class="grid items-start gap-4"
            :class="
                site ? 'lg:grid-cols-[21rem_minmax(0,1fr)]' : 'md:grid-cols-2'
            "
        >
            <section class="space-y-3 rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Workplace details</h2>
                <dl class="divide-y border-t text-sm">
                    <div
                        v-for="row in rows"
                        :key="row.label"
                        class="flex justify-between gap-3 py-2.5 last:pb-0"
                    >
                        <dt class="shrink-0 text-muted-foreground">
                            {{ row.label }}
                        </dt>
                        <dd
                            class="text-right font-medium wrap-anywhere tabular-nums"
                        >
                            {{ row.value }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section
                v-if="site"
                class="min-w-0 overflow-hidden rounded-xl border bg-card lg:col-start-2 lg:row-span-3"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 p-5"
                >
                    <h2 class="font-semibold">Location and geofence</h2>
                    <span
                        class="inline-flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <span
                            class="size-3 rounded-full border-2 border-blue-600 bg-blue-500/15"
                        ></span>
                        {{ site.geofence_radius_meters }} m radius
                    </span>
                </div>
                <GeofenceMap
                    :workplaces="[site]"
                    height-class="h-[420px] lg:h-[560px]"
                    class="rounded-none! border-x-0!"
                />
                <p class="px-5 py-3 text-sm text-muted-foreground">
                    GPS readings less precise than
                    {{ site.max_gps_accuracy_meters }} m are flagged for review.
                </p>
            </section>
            <section
                class="space-y-3 rounded-xl border bg-card p-5"
                :class="
                    site ? 'lg:col-start-1' : 'md:col-start-2 md:row-span-2'
                "
            >
                <div class="space-y-1">
                    <h2 class="font-semibold">Workplace QR code</h2>

                    <p
                        v-if="!workplace.is_active"
                        role="status"
                        class="text-sm text-amber-700 dark:text-amber-300"
                    >
                        Activate this workplace before using its QR code for
                        attendance.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-4">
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
                        class="aspect-square w-28 rounded-md border bg-white"
                        @error="previewFailed = true"
                    />
                    <div class="grid gap-2">
                        <Button size="sm" as-child>
                            <a
                                aria-label="Download QR PNG"
                                :href="
                                    qr.url({
                                        workplace: workplace.id,
                                        format: 'png',
                                    })
                                "
                                ><Download /> QR PNG</a
                            >
                        </Button>
                        <Button size="sm" variant="outline" as-child>
                            <a
                                aria-label="Download scan URL CSV"
                                :href="
                                    qr.url({
                                        workplace: workplace.id,
                                        format: 'csv',
                                    })
                                "
                                ><Download /> Scan URL CSV</a
                            >
                        </Button>
                    </div>
                </div>
            </section>

            <section class="space-y-3 self-start rounded-xl border bg-card p-5">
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
