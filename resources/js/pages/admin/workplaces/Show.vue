<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Building2,
    Download,
    Expand,
    FileSpreadsheet,
    KeyRound,
    MapPin,
    Pencil,
    QrCode,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import WorkplaceEditor from '@/components/dtr/WorkplaceEditor.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogTrigger,
} from '@/components/ui/dialog';
import { index as users } from '@/routes/admin/users';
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
    officerCount: number | null;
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
    <div class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-6">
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
                    <h1
                        class="text-2xl font-semibold tracking-tight md:text-3xl"
                    >
                        {{ workplace.name }}
                    </h1>
                    <StatusBadge
                        :tone="workplace.is_active ? 'green' : 'gray'"
                        :label="workplace.is_active ? 'Active' : 'Archived'"
                    />
                </div>
                <p
                    v-if="workplace.address"
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <MapPin class="size-4 shrink-0" /> {{ workplace.address }}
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
                site
                    ? 'lg:grid-cols-[21rem_minmax(0,1fr)]'
                    : 'lg:grid-cols-[1.15fr_1fr] lg:items-stretch'
            "
        >
            <section class="min-w-0 space-y-4 rounded-xl border bg-card p-5">
                <h2 class="flex items-center gap-2 font-semibold">
                    <Building2 class="size-5 text-primary" /> Workplace details
                </h2>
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
                    <div
                        v-if="officerCount != null"
                        class="flex justify-between gap-3 pt-3"
                    >
                        <dt class="text-muted-foreground">Field Officers</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ officerCount }}
                        </dd>
                    </div>
                </dl>
                <Button
                    v-if="auth.isClusterHead"
                    as-child
                    variant="outline"
                    class="min-h-11 w-full justify-between"
                >
                    <Link :href="users()"
                        ><Users />View users<ArrowRight class="ml-auto"
                    /></Link>
                </Button>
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
                class="flex min-w-0 flex-col items-center justify-center gap-4 rounded-xl border bg-card p-5 text-center"
                :class="
                    site ? 'lg:col-start-1' : 'order-first lg:row-span-2 lg:p-7'
                "
            >
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <QrCode class="size-5 text-primary" />Workplace QR code
                </h2>
                <p
                    v-if="!workplace.is_active"
                    role="status"
                    class="text-sm text-amber-700 dark:text-amber-300"
                >
                    Activate this workplace before using its QR code for
                    attendance.
                </p>
                <p v-else class="max-w-sm text-sm text-muted-foreground">
                    Scan from Attendance to time in or out at this workplace.
                </p>
                <p
                    v-if="previewFailed"
                    role="status"
                    class="px-2 py-8 text-sm text-muted-foreground"
                >
                    The preview could not load. You can still download the QR
                    code.
                </p>
                <Dialog v-else>
                    <DialogTrigger as-child>
                        <button
                            type="button"
                            class="group flex w-full flex-col items-center gap-2 rounded-lg focus-visible:outline-2 focus-visible:outline-primary"
                            :class="site ? 'max-w-44' : 'max-w-64'"
                            aria-label="Enlarge workplace QR code"
                        >
                            <img
                                :src="qrPreview.url(workplace.id)"
                                :alt="
                                    'Attendance QR code for ' + workplace.name
                                "
                                width="720"
                                height="720"
                                class="aspect-square w-full rounded-xl border bg-white p-3 shadow-sm"
                                @error="previewFailed = true"
                            />
                            <span
                                class="flex items-center gap-1.5 text-sm font-medium text-primary group-hover:underline"
                                ><Expand class="size-4" />Enlarge QR code</span
                            >
                        </button>
                    </DialogTrigger>
                    <DialogContent
                        class="max-h-[95dvh] overflow-y-auto sm:max-w-2xl"
                    >
                        <DialogTitle class="pr-6 wrap-anywhere">{{
                            workplace.name
                        }}</DialogTitle>
                        <DialogDescription>{{
                            workplace.is_active
                                ? 'Scan this QR code from Attendance.'
                                : 'This workplace is archived.'
                        }}</DialogDescription>
                        <img
                            :src="qrPreview.url(workplace.id)"
                            alt="Workplace attendance QR code"
                            class="mx-auto aspect-square w-full max-w-[65dvh] rounded-xl bg-white p-4"
                        />
                    </DialogContent>
                </Dialog>
                <div
                    class="flex w-full flex-wrap justify-center gap-2 border-t pt-4"
                >
                    <Button class="min-h-11 grow" as-child>
                        <a
                            :href="
                                qr.url({
                                    workplace: workplace.id,
                                    format: 'png',
                                })
                            "
                            ><Download />Download PNG</a
                        >
                    </Button>
                    <Button class="min-h-11 grow" variant="outline" as-child>
                        <a
                            :href="
                                qr.url({
                                    workplace: workplace.id,
                                    format: 'csv',
                                })
                            "
                            ><FileSpreadsheet />Scan URL (CSV)</a
                        >
                    </Button>
                </div>
            </section>
            <section
                class="flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-5"
            >
                <h2 class="flex items-center gap-2 font-semibold">
                    <KeyRound class="size-5 text-primary" /> One-time access
                    codes
                </h2>
                <p class="text-sm leading-relaxed text-muted-foreground">
                    Employees who can’t scan the QR code can request a
                    single-use code from their Attendance page.
                </p>
                <Button
                    v-if="
                        (auth.isHumanResources || auth.isClusterHead) &&
                        workplace.is_active
                    "
                    variant="outline"
                    class="mt-auto min-h-11 justify-between"
                    as-child
                >
                    <Link
                        :href="
                            accessCodes({ query: { workplace: workplace.id } })
                        "
                        >Review requests<ArrowRight
                    /></Link>
                </Button>
            </section>
        </div>
    </div>
</template>
