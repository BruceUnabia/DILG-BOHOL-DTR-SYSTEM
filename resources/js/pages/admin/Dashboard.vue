<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import HrDashboard from '@/components/dtr/HrDashboard.vue';
import StatTile from '@/components/dtr/StatTile.vue';
import { formatDateTime, formatMeters, todayDate } from '@/lib/dtr';
import { dashboard } from '@/routes/admin';
import {
    index as attendance,
    show as showRecord,
} from '@/routes/admin/attendance';
import { index as corrections } from '@/routes/admin/corrections';
import { index as outsideWork } from '@/routes/admin/outside-work';
import { show as employeeProfile } from '@/routes/admin/employees';
import type { AttendanceRecord, DashboardStats } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

defineProps<{
    stats: DashboardStats;
    serverTime: string;
    recentRecords: { data: AttendanceRecord[] };
}>();

const today = todayDate();
const auth = usePage().props.auth;
const todayQuery = { date_basis: 'recorded', date_from: today, date_to: today };
</script>

<template>
    <div>
        <HrDashboard
            v-if="auth.isHumanResources"
            :stats="stats"
            :records="recentRecords.data"
            :server-time="serverTime"
        />
        <div v-else class="flex flex-col gap-6 p-4 md:p-6">
            <Head title="Admin dashboard" />
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Attendance overview
                </h1>
                <p class="text-sm text-muted-foreground">
                    Today's attendance, location flags and requests for review.
                </p>
            </div>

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

                <section class="overflow-hidden rounded-xl border bg-card">
                    <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                        Requests awaiting review
                    </h2>
                    <div class="grid grid-cols-2 divide-x">
                        <StatTile
                            label="Corrections"
                            :value="stats.pendingCorrections"
                            tone="yellow"
                            :href="
                                corrections({ query: { status: 'pending' } })
                            "
                        />
                        <StatTile
                            label="Official Business"
                            :value="stats.pendingOutsideWork"
                            tone="yellow"
                            :href="
                                outsideWork({ query: { status: 'awaiting' } })
                            "
                        />
                    </div>
                </section>
            </div>

            <section class="overflow-hidden rounded-xl border bg-card">
                <div
                    class="flex items-center justify-between border-b px-4 py-2.5"
                >
                    <h2 class="text-sm font-semibold">Latest transactions</h2>
                    <Link
                        :href="attendance()"
                        class="inline-flex min-h-11 items-center text-sm text-primary hover:underline"
                        >View all</Link
                    >
                </div>
                <div class="overflow-x-auto">
                    <table
                        class="w-full min-w-[54rem] table-fixed text-sm wrap-anywhere"
                    >
                        <thead
                            class="bg-muted/50 text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="px-4 py-2 font-medium">
                                    Transaction
                                </th>
                                <th class="w-[28%] px-4 py-2 font-medium">
                                    Employee
                                </th>
                                <th class="w-[12%] px-4 py-2 font-medium">
                                    Type
                                </th>
                                <th class="px-4 py-2 font-medium">
                                    Server time
                                </th>
                                <th class="px-4 py-2 font-medium">Location</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-if="recentRecords.data.length === 0">
                                <td
                                    colspan="5"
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
                                        class="font-mono text-primary hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                                        >{{ record.transaction_number }}</Link
                                    >
                                </td>
                                <td class="px-4 py-2">
                                    <Link
                                        v-if="record.employee"
                                        :href="
                                            employeeProfile(record.employee.id)
                                        "
                                        class="text-primary underline-offset-4 hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                                        ><EmployeeIdentity
                                            :name="record.employee.full_name"
                                            :office="
                                                record.employee.assigned_office
                                            "
                                    /></Link>
                                </td>
                                <td class="px-4 py-2">
                                    {{ record.type_label }}
                                </td>
                                <td class="px-4 py-2">
                                    {{ formatDateTime(record.recorded_at) }}
                                </td>
                                <td class="px-4 py-2">
                                    <div class="flex items-center gap-2">
                                        <GeofenceBadge
                                            :status="record.geofence_status"
                                        />
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{
                                                formatMeters(
                                                    record.distance_meters,
                                                )
                                            }}</span
                                        >
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
