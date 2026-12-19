<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowUpRight } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { reactive } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { getInitials } from '@/composables/useInitials';
import {
    formatDateTime,
    formatMeters,
    formatShortDate,
    formatTime,
} from '@/lib/dtr';
import { index, show } from '@/routes/admin/attendance';
import { index as corrections } from '@/routes/admin/corrections';
import { show as employeeProfile } from '@/routes/admin/employees';
import type { AttendanceRecord, ResourcePage } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Attendance', href: index() }] },
});

const avatarColors = [
    'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
    'bg-violet-100 text-violet-800 dark:bg-violet-900 dark:text-violet-200',
    'bg-teal-100 text-teal-800 dark:bg-teal-900 dark:text-teal-200',
];

const rowColors = {
    outside: 'bg-rose-500/8 shadow-[inset_3px_0_0_var(--color-rose-400)]',
    unverified: 'bg-amber-500/8 shadow-[inset_3px_0_0_var(--color-amber-400)]',
    within: '',
};

const props = defineProps<{
    records: ResourcePage<AttendanceRecord>;
    filters: Record<string, string | undefined>;
    workplaces: { id: number; name: string }[];
}>();

const filters = reactive({
    exception: props.filters.exception ?? '',
    search: props.filters.search ?? '',
    type: props.filters.type ?? '',
    geofence_status: props.filters.geofence_status ?? '',
    location_source: props.filters.location_source ?? '',
    photo_status: props.filters.photo_status ?? '',
    workplace_id: props.filters.workplace_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

watchDebounced(
    filters,
    () => {
        const query = Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value !== ''),
        );
        router.get(index.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    },
    { debounce: 350, deep: true },
);

function reset(): void {
    Object.keys(filters).forEach(
        (key) => (filters[key as keyof typeof filters] = ''),
    );
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Attendance records" />
        <div class="space-y-1">
            <h1 class="text-xl font-semibold tracking-tight">
                {{
                    filters.exception
                        ? 'Attendance exceptions'
                        : 'Attendance records'
                }}
            </h1>
            <p v-if="filters.exception" class="text-sm text-muted-foreground">
                Missing time-outs appear after the day of the time-in. Location
                flags show the recorded verification outcome.
            </p>
        </div>

        <div
            class="grid grid-cols-1 items-end gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 [&>select]:w-full"
        >
            <select
                v-model="filters.exception"
                :class="selectClass"
                aria-label="Attendance exception"
            >
                <option value="">All attendance records</option>
                <option value="all">All exceptions</option>
                <option value="missing_time_out">Missing time-out</option>
                <option value="unverified">Unverified location</option>
                <option value="outside">Outside geofence</option>
            </select>
            <Input
                v-model="filters.search"
                aria-label="Search attendance records"
                placeholder="Search by name, employee code or DTR number"
                class="row-start-1 sm:col-span-2"
            />
            <select
                v-model="filters.type"
                :class="selectClass"
                aria-label="Type"
            >
                <option value="">All types</option>
                <option value="time_in">Time-in</option>
                <option value="time_out">Time-out</option>
            </select>
            <select
                v-model="filters.geofence_status"
                :class="selectClass"
                aria-label="Geofence"
            >
                <option value="">All locations</option>
                <option value="within">Within</option>
                <option value="outside">Outside</option>
                <option value="unverified">Unverified</option>
            </select>
            <select
                v-model="filters.photo_status"
                :class="selectClass"
                aria-label="Attendance photo"
            >
                <option value="">All photo statuses</option>
                <option value="has">With a photo record</option>
                <option value="none">No photo</option>
                <option value="awaiting_upload">Local · Pending</option>
                <option value="uploading">Queued or uploading</option>
                <option value="failed">Transfer failed</option>
                <option value="uploaded">Verified on Drive</option>
                <option value="recovery">Local + Drive</option>
                <option value="drive">Drive only</option>
                <option value="issues">Check storage</option>
            </select>
            <select
                v-model="filters.location_source"
                :class="selectClass"
                aria-label="Source"
            >
                <option value="">Any source</option>
                <option value="gps">GPS</option>
                <option value="simulated">Simulated</option>
                <option value="none">No location</option>
            </select>
            <select
                v-model="filters.workplace_id"
                :class="selectClass"
                aria-label="Workplace"
            >
                <option value="">All workplaces</option>
                <option
                    v-for="workplace in workplaces"
                    :key="workplace.id"
                    :value="String(workplace.id)"
                >
                    {{ workplace.name }}
                </option>
            </select>
            <label
                class="flex items-center gap-2 text-sm text-muted-foreground"
            >
                From
                <Input v-model="filters.date_from" type="date" />
            </label>
            <label
                class="flex items-center gap-2 text-sm text-muted-foreground"
            >
                To <Input v-model="filters.date_to" type="date" />
            </label>
            <Button variant="ghost" size="sm" @click="reset">Clear</Button>
        </div>

        <section
            aria-label="Attendance records"
            class="divide-y overflow-hidden rounded-xl border bg-card xl:hidden"
        >
            <p
                v-if="!records.data.length"
                class="p-4 text-sm text-muted-foreground"
            >
                No records match these filters.
            </p>
            <details
                v-for="record in records.data"
                :key="record.id"
                class="px-4 py-1 wrap-anywhere"
                :class="rowColors[record.geofence_status]"
            >
                <summary class="cursor-pointer py-3 text-sm">
                    <strong>{{
                        record.employee?.full_name || record.transaction_number
                    }}</strong>
                    <span class="mt-1 block text-muted-foreground"
                        >{{ record.type_label }} ·
                        {{ formatDateTime(record.recorded_at) }}</span
                    >
                    <span v-if="record.voided_at" class="text-destructive"
                        >Voided</span
                    >
                    <span
                        v-if="record.missing_time_out"
                        class="mr-2 text-xs font-semibold text-primary"
                        >Missing time-out</span
                    >
                    <GeofenceBadge :status="record.geofence_status" />
                    <span class="ml-2 text-xs text-muted-foreground">{{
                        record.photo_location
                    }}</span>
                </summary>
                <div class="grid gap-1 pb-3 text-sm">
                    <p>{{ record.workplace?.name }}</p>
                    <Link
                        v-if="record.latest_correction_status"
                        :href="corrections({ query: { record: record.id } })"
                        class="inline-flex min-h-11 w-fit items-center gap-2 text-primary underline"
                    >
                        Correction
                        <RequestStatusBadge
                            :status="record.latest_correction_status"
                        />
                    </Link>
                    <p v-if="record.is_adjusted">
                        Effective {{ formatDateTime(record.effective_at) }}
                    </p>
                    <p v-if="record.source === 'correction'">Via correction</p>
                    <p>
                        Distance {{ formatMeters(record.distance_meters) }} ·
                        GPS accuracy
                        {{ formatMeters(record.gps_accuracy_meters) }}
                    </p>
                    <Link
                        v-if="record.employee"
                        :href="employeeProfile(record.employee.id)"
                        class="inline-flex min-h-11 items-center text-primary underline"
                        >Employee {{ record.employee.employee_code }}</Link
                    >
                    <Link
                        :href="show(record.id)"
                        class="inline-flex min-h-11 items-center text-primary underline"
                        >View {{ record.transaction_number }}</Link
                    >
                </div>
            </details>
        </section>
        <div class="hidden overflow-x-auto rounded-xl border bg-card xl:block">
            <table class="w-full text-sm">
                <thead
                    class="border-b bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Transaction</th>
                        <th class="px-3 py-2 font-medium">Employee</th>
                        <th class="px-3 py-3 font-medium">Time</th>
                        <th class="px-3 py-2 font-medium">Workplace</th>
                        <th class="px-3 py-2 font-medium">Geofence</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Distance
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="records.data.length === 0">
                        <td
                            colspan="6"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No records match these filters.
                        </td>
                    </tr>
                    <tr
                        v-for="record in records.data"
                        :key="record.id"
                        class="hover:brightness-95 dark:hover:brightness-110"
                        :class="rowColors[record.geofence_status]"
                    >
                        <td class="px-3 py-3">
                            <Link
                                :href="show(record.id)"
                                class="font-mono text-xs whitespace-nowrap text-muted-foreground hover:text-primary hover:underline"
                                >{{ record.transaction_number }}</Link
                            >
                            <span
                                class="mt-1 block w-fit rounded bg-muted px-1.5 py-0.5 text-xs"
                                >{{ record.photo_location }}</span
                            >
                            <p
                                v-if="record.missing_time_out"
                                class="text-xs font-semibold text-primary"
                            >
                                Missing time-out
                            </p>
                            <Link
                                v-if="record.latest_correction_status"
                                :href="
                                    corrections({
                                        query: { record: record.id },
                                    })
                                "
                                class="mt-1 inline-flex items-center gap-1 text-xs text-primary underline"
                            >
                                Correction
                                <RequestStatusBadge
                                    :status="record.latest_correction_status"
                                />
                            </Link>
                            <div
                                v-if="record.source === 'correction'"
                                class="text-[11px] text-muted-foreground"
                            >
                                via correction
                            </div>
                            <div
                                v-if="record.voided_at"
                                class="text-xs text-red-700 dark:text-red-300"
                            >
                                voided
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <Link
                                v-if="record.employee"
                                :href="employeeProfile(record.employee.id)"
                                class="flex items-center gap-2.5 hover:underline"
                            >
                                <span
                                    aria-hidden="true"
                                    class="grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold"
                                    :class="
                                        avatarColors[
                                            record.employee.id %
                                                avatarColors.length
                                        ]
                                    "
                                >
                                    {{
                                        getInitials(
                                            record.employee.full_name.replace(
                                                /\s+\([^()]*\)$/,
                                                '',
                                            ),
                                        )
                                    }}
                                </span>
                                <span
                                    class="min-w-0 font-semibold wrap-anywhere"
                                >
                                    {{ record.employee.full_name }}
                                    <span
                                        class="block text-xs font-normal text-muted-foreground"
                                        >{{
                                            record.employee.employee_code
                                        }}</span
                                    >
                                </span>
                            </Link>
                            <span v-else>—</span>
                        </td>
                        <td class="px-3 py-3">
                            <time
                                :datetime="record.recorded_at"
                                :title="formatDateTime(record.recorded_at)"
                                class="flex items-center gap-1.5 font-semibold whitespace-nowrap"
                            >
                                <component
                                    :is="
                                        record.type === 'time_in'
                                            ? ArrowDownLeft
                                            : ArrowUpRight
                                    "
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {{ formatTime(record.recorded_at) }}
                            </time>
                            <div
                                class="text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{
                                    record.type === 'time_in'
                                        ? 'Time-in'
                                        : 'Time-out'
                                }}
                                · {{ formatShortDate(record.recorded_at) }}
                            </div>
                            <div
                                v-if="record.is_adjusted"
                                class="text-xs text-sky-700 dark:text-sky-300"
                            >
                                Effective
                                {{ formatDateTime(record.effective_at) }}
                            </div>
                        </td>
                        <td class="px-3 py-3 wrap-anywhere">
                            {{ record.workplace?.name }}
                        </td>
                        <td class="px-3 py-3">
                            <GeofenceBadge :status="record.geofence_status" />
                        </td>
                        <td
                            class="px-3 py-3 text-right whitespace-nowrap tabular-nums"
                        >
                            <span
                                class="font-semibold"
                                :class="{
                                    'text-rose-700 dark:text-rose-300':
                                        record.geofence_status === 'outside',
                                }"
                                >{{
                                    formatMeters(record.distance_meters)
                                }}</span
                            >
                            <div
                                v-if="record.gps_accuracy_meters !== null"
                                class="text-xs text-muted-foreground"
                                title="GPS accuracy"
                            >
                                <span class="sr-only">GPS accuracy </span>±{{
                                    formatMeters(record.gps_accuracy_meters)
                                }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationLinks
            :links="records.meta.links"
            :from="records.meta.from"
            :to="records.meta.to"
            :total="records.meta.total"
        />
    </div>
</template>
