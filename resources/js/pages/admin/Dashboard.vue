<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle } from '@lucide/vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import StatTile from '@/components/dtr/StatTile.vue';
import UploadStatusBadge from '@/components/dtr/UploadStatusBadge.vue';
import { formatDateTime, formatMeters, todayDate } from '@/lib/dtr';
import { dashboard } from '@/routes/admin';
import {
    index as attendance,
    show as showRecord,
} from '@/routes/admin/attendance';
import { index as corrections } from '@/routes/admin/corrections';
import { index as employees } from '@/routes/admin/employees';
import { show as googleDrive } from '@/routes/admin/google-drive';
import { index as outsideWork } from '@/routes/admin/outside-work';
import { index as photos } from '@/routes/admin/photos';
import type { AttendancePhoto, AttendanceRecord } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

defineProps<{
    stats: {
        totalEmployees: number;
        todayTimeIns: number;
        todayTimeOuts: number;
        currentlyClockedIn: number;
        outsideToday: number;
        unverifiedToday: number;
        pendingUploads: number;
        uploadedPhotos: number;
        failedUploads: number;
        pendingCorrections: number;
        pendingOutsideWork: number;
    };
    recentRecords: { data: AttendanceRecord[] };
    failedPhotos: { data: AttendancePhoto[] };
    driveConnected: boolean;
}>();

const today = todayDate();
const auth = usePage().props.auth;
const requestStatus = auth.isHumanResources ? 'endorsed' : 'pending';
const todayQuery = { date_from: today, date_to: today };
</script>

<template>
    <Head title="Admin dashboard" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Attendance overview
            </h1>
            <p class="text-sm text-muted-foreground">
                Today's activity, location flags and Google Drive uploads.
            </p>
        </div>

        <Link
            v-if="auth.isHumanResources && !driveConnected"
            :href="googleDrive()"
            class="flex items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
        >
            <AlertTriangle class="size-5 shrink-0" />
            Google Drive is not connected yet, so verification photos cannot be
            uploaded. Set it up →
        </Link>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="overflow-hidden rounded-xl border bg-card">
                <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                    Attendance today
                </h2>
                <div
                    class="grid grid-cols-2 divide-x divide-y sm:grid-cols-4 sm:divide-y-0"
                >
                    <StatTile
                        label="Total employees"
                        :value="stats.totalEmployees"
                        :href="auth.isHumanResources ? employees() : undefined"
                    />
                    <StatTile
                        label="Time-ins"
                        :value="stats.todayTimeIns"
                        :href="
                            attendance({
                                query: { ...todayQuery, type: 'time_in' },
                            })
                        "
                    />
                    <StatTile
                        label="Time-outs"
                        :value="stats.todayTimeOuts"
                        :href="
                            attendance({
                                query: { ...todayQuery, type: 'time_out' },
                            })
                        "
                    />
                    <StatTile
                        label="Clocked in now"
                        :value="stats.currentlyClockedIn"
                        tone="green"
                    />
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border bg-card">
                <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                    Location flags today
                </h2>
                <div class="grid grid-cols-2 divide-x">
                    <StatTile
                        label="Outside geofence"
                        :value="stats.outsideToday"
                        tone="red"
                        :href="
                            attendance({
                                query: {
                                    ...todayQuery,
                                    geofence_status: 'outside',
                                },
                            })
                        "
                    />
                    <StatTile
                        label="Unverified location"
                        :value="stats.unverifiedToday"
                        tone="yellow"
                        :href="
                            attendance({
                                query: {
                                    ...todayQuery,
                                    geofence_status: 'unverified',
                                },
                            })
                        "
                    />
                </div>
            </section>

            <section
                v-if="auth.isHumanResources"
                class="overflow-hidden rounded-xl border bg-card"
            >
                <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                    Google Drive uploads
                </h2>
                <div class="grid grid-cols-3 divide-x">
                    <StatTile
                        label="Pending"
                        :value="stats.pendingUploads"
                        tone="yellow"
                        :href="
                            photos({
                                query: { upload_status: 'awaiting_upload' },
                            })
                        "
                    />
                    <StatTile
                        label="Uploaded"
                        :value="stats.uploadedPhotos"
                        tone="green"
                        :href="photos({ query: { upload_status: 'uploaded' } })"
                    />
                    <StatTile
                        label="Failed"
                        :value="stats.failedUploads"
                        tone="red"
                        :href="photos({ query: { upload_status: 'failed' } })"
                    />
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border bg-card">
                <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                    Pending requests
                </h2>
                <div class="grid grid-cols-2 divide-x">
                    <StatTile
                        label="Corrections"
                        :value="stats.pendingCorrections"
                        tone="yellow"
                        :href="
                            corrections({ query: { status: requestStatus } })
                        "
                    />
                    <StatTile
                        label="Official Business"
                        :value="stats.pendingOutsideWork"
                        tone="yellow"
                        :href="
                            outsideWork({ query: { status: requestStatus } })
                        "
                    />
                </div>
            </section>
        </div>

        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="flex items-center justify-between border-b px-4 py-2.5">
                <h2 class="text-sm font-semibold">Latest transactions</h2>
                <Link
                    :href="attendance()"
                    class="text-sm text-primary hover:underline"
                    >View all</Link
                >
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Transaction</th>
                            <th class="px-4 py-2 font-medium">Employee</th>
                            <th class="px-4 py-2 font-medium">Type</th>
                            <th class="px-4 py-2 font-medium">Server time</th>
                            <th class="px-4 py-2 font-medium">Location</th>
                            <th class="px-4 py-2 font-medium">Photo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="recentRecords.data.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No attendance recorded yet.
                            </td>
                        </tr>
                        <tr
                            v-for="record in recentRecords.data"
                            :key="record.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="px-4 py-2">
                                <Link
                                    :href="showRecord(record.id)"
                                    class="font-mono text-primary hover:underline"
                                    >{{ record.transaction_number }}</Link
                                >
                            </td>
                            <td class="px-4 py-2">
                                {{ record.employee?.full_name }}
                                <span class="text-xs text-muted-foreground">{{
                                    record.employee?.employee_code
                                }}</span>
                            </td>
                            <td class="px-4 py-2">{{ record.type_label }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">
                                {{ formatDateTime(record.recorded_at) }}
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <GeofenceBadge
                                        :status="record.geofence_status"
                                        :simulated="record.is_simulated"
                                    />
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            formatMeters(record.distance_meters)
                                        }}</span
                                    >
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <UploadStatusBadge
                                    v-if="record.type === 'time_out'"
                                    :status="record.photo?.upload_status"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="failedPhotos.data.length"
            class="overflow-hidden rounded-xl border border-red-200 bg-card dark:border-red-500/30"
        >
            <div class="flex items-center justify-between border-b px-4 py-2.5">
                <h2
                    class="text-sm font-semibold text-red-700 dark:text-red-400"
                >
                    Failed Drive uploads
                </h2>
                <Link
                    :href="photos({ query: { upload_status: 'failed' } })"
                    class="text-sm text-primary hover:underline"
                    >Review & retry</Link
                >
            </div>
            <ul class="divide-y text-sm">
                <li
                    v-for="photo in failedPhotos.data"
                    :key="photo.id"
                    class="px-4 py-2"
                >
                    <span class="font-mono">{{
                        photo.processed_filename
                    }}</span>
                    <span class="ml-2 text-xs text-muted-foreground">{{
                        photo.last_upload_error
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
