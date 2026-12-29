<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowUpRight, RotateCcw, Search, X } from '@lucide/vue';
import { computed, reactive } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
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

import { useListContext } from '@/composables/useListContext';
const { detailOptions, rememberPosition } = useListContext();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Attendance Records', href: index() }] },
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
    date_basis: props.filters.date_basis ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

const photoLabels: Record<string, string> = {
    has: 'With photo',
    none: 'No photo',
    awaiting_upload: 'Pending upload',
    uploading: 'Upload in progress',
    failed: 'Transfer failed',
    uploaded: 'Verified on Drive',
    recovery: 'Local + Drive',
    drive: 'Drive only',
    issues: 'Storage issues',
};

const hasFilters = computed(() => Object.values(filters).some(Boolean));
const { busy, error, retry, retryable } = useAutoFilters(
    index.url(),
    () => ({
        ...filters,
        search: filters.search.trim(),
    }),
    { only: ['records', 'filters'] },
);

function reconcileFilters(
    changed: 'exception' | 'type' | 'geofence_status',
): void {
    const { exception, type, geofence_status } = filters;
    if (exception === 'missing_time_out' && type === 'time_out') {
        if (changed === 'exception') filters.type = '';
        else filters.exception = '';
    }
    if (
        (exception === 'outside' || exception === 'unverified') &&
        geofence_status &&
        exception !== geofence_status
    ) {
        if (changed === 'exception') filters.geofence_status = '';
        else filters.exception = '';
    }
}

function reset(): void {
    Object.keys(filters).forEach(
        (key) => (filters[key as keyof typeof filters] = ''),
    );
}

const selectClass =
    'h-10 w-full min-w-0 rounded-md border border-input bg-background px-3 text-base font-normal text-foreground sm:text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Attendance records" />
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-semibold tracking-tight">
                Attendance records
            </h1>
            <Button
                type="button"
                variant="outline"
                class="h-10 cursor-pointer"
                :disabled="!hasFilters"
                @click="reset"
            >
                <RotateCcw aria-hidden="true" />Clear filters
            </Button>
        </header>

        <section
            aria-label="Attendance filters"
            class="grid grid-cols-1 gap-3 rounded-xl border bg-card p-4 min-[360px]:grid-cols-2 xl:grid-cols-4 [&>label]:grid [&>label]:min-w-0 [&>label]:grid-cols-1 [&>label]:gap-1.5 [&>label]:text-sm [&>label]:font-medium"
        >
            <label
                >Search
                <span class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="filters.search"
                        type="search"
                        maxlength="100"
                        placeholder="Name, employee code or DTR number"
                        class="h-10 pl-9 font-normal"
                    />
                </span>
            </label>
            <label class="max-sm:col-span-full"
                >Records
                <select
                    v-model="filters.exception"
                    :class="selectClass"
                    @change="reconcileFilters('exception')"
                >
                    <option value="">All records</option>
                    <option value="all">All exceptions</option>
                    <option value="duplicate">Possible duplicates</option>
                    <option value="missing_time_out">Missing time-out</option>
                    <option value="unverified">Unverified location</option>
                    <option value="outside">Outside geofence</option>
                </select>
            </label>
            <label class="min-[360px]:max-sm:row-start-4"
                >Type
                <select
                    v-model="filters.type"
                    :class="selectClass"
                    @change="reconcileFilters('type')"
                >
                    <option value="">All types</option>
                    <option value="time_in">Time-in</option>
                    <option value="time_out">Time-out</option>
                </select>
            </label>
            <label class="max-sm:col-span-full"
                >Workplace
                <select v-model="filters.workplace_id" :class="selectClass">
                    <option value="">All workplaces</option>
                    <option
                        v-for="workplace in workplaces"
                        :key="workplace.id"
                        :value="String(workplace.id)"
                    >
                        {{ workplace.name }}
                    </option>
                </select>
            </label>
            <label
                >Geofence
                <select
                    v-model="filters.geofence_status"
                    :class="selectClass"
                    @change="reconcileFilters('geofence_status')"
                >
                    <option value="">All locations</option>
                    <option value="within">Within</option>
                    <option value="outside">Outside</option>
                    <option value="unverified">Unverified</option>
                </select>
            </label>
            <label
                >Date filter
                <select v-model="filters.date_basis" :class="selectClass">
                    <option value="">Work date</option>
                    <option value="recorded">Date recorded</option>
                </select>
            </label>
            <label
                >From
                <Input
                    v-model="filters.date_from"
                    type="date"
                    :max="filters.date_to || undefined"
                    class="h-10 font-normal"
                />
            </label>
            <label
                >To
                <Input
                    v-model="filters.date_to"
                    type="date"
                    :min="filters.date_from || undefined"
                    class="h-10 font-normal"
                />
            </label>
            <div
                v-if="filters.photo_status || filters.location_source"
                class="col-span-full flex flex-wrap gap-2"
            >
                <Button
                    v-if="filters.photo_status"
                    variant="secondary"
                    size="sm"
                    @click="filters.photo_status = ''"
                >
                    <span class="sr-only">Remove photo filter</span
                    >{{ photoLabels[filters.photo_status]
                    }}<X aria-hidden="true" />
                </Button>
                <Button
                    v-if="filters.location_source"
                    variant="secondary"
                    size="sm"
                    @click="filters.location_source = ''"
                >
                    <span class="sr-only">Remove</span>Location source &middot;
                    {{
                        filters.location_source === 'gps'
                            ? 'GPS'
                            : filters.location_source
                    }}<X aria-hidden="true" />
                </Button>
            </div>
        </section>
        <div
            class="flex min-h-5 flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
        >
            <FilterFeedback
                v-if="busy || error"
                :busy="busy"
                :error="error"
                :retryable="retryable"
                @retry="retry"
            />
            <span v-else role="status"
                >{{ records.meta.total }}
                {{ records.meta.total === 1 ? 'record' : 'records' }}</span
            >
            <span
                v-if="
                    filters.exception === 'missing_time_out' ||
                    filters.exception === 'all'
                "
                >Missing time-outs appear the day after time-in.</span
            >
        </div>

        <template v-if="!busy && !error"
            ><section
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
                        <EmployeeIdentity
                            v-if="record.employee"
                            :name="record.employee.full_name"
                            :office="record.employee.assigned_office"
                            class="inline-block max-w-[90%] align-top"
                        /><strong v-else>{{
                            record.transaction_number
                        }}</strong>
                        <span class="mt-1 block text-muted-foreground"
                            >{{ record.type_label }} ·
                            {{ formatDateTime(record.effective_at) }}</span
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
                        <p>
                            Attendance site &middot;
                            {{ record.workplace?.name }}
                        </p>
                        <Link
                            v-if="record.latest_correction_status"
                            :href="
                                corrections({ query: { record: record.id } })
                            "
                            class="inline-flex min-h-11 w-fit items-center gap-2 text-primary underline"
                        >
                            Correction
                            <RequestStatusBadge
                                :status="record.latest_correction_status"
                            />
                        </Link>
                        <p v-if="record.is_adjusted">
                            Recorded {{ formatDateTime(record.recorded_at) }}
                        </p>
                        <p v-if="record.source === 'correction'">
                            Via correction
                        </p>
                        <p>
                            Distance
                            {{ formatMeters(record.distance_meters) }} · GPS
                            accuracy
                            {{ formatMeters(record.gps_accuracy_meters) }}
                        </p>
                        <Link
                            v-if="record.employee"
                            :href="employeeProfile(record.employee.id)"
                            class="inline-flex min-h-11 items-center text-primary underline"
                            >Employee {{ record.employee.employee_code }}</Link
                        >
                        <Link
                            :href="show(record.id, detailOptions)"
                            @before="rememberPosition"
                            class="inline-flex min-h-11 items-center text-primary underline"
                            >View {{ record.transaction_number }}</Link
                        >
                    </div>
                </details>
            </section>
            <div
                class="hidden overflow-x-auto rounded-xl border bg-card xl:block"
            >
                <table class="w-full min-w-[60rem] table-fixed text-sm">
                    <thead
                        class="border-b bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2 font-medium">Transaction</th>
                            <th class="w-[24%] px-3 py-2 font-medium">
                                Employee
                            </th>
                            <th class="px-3 py-3 font-medium">Time</th>
                            <th class="px-3 py-2 font-medium">
                                Attendance site
                            </th>
                            <th class="px-3 py-2 font-medium">Geofence</th>
                            <th class="w-28 px-3 py-2 text-right font-medium">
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
                                    :href="show(record.id, detailOptions)"
                                    @before="rememberPosition"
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
                                        :status="
                                            record.latest_correction_status
                                        "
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
                                    <EmployeeIdentity
                                        :name="record.employee.full_name"
                                        :office="
                                            record.employee.assigned_office
                                        "
                                /></Link>
                                <span v-else>—</span>
                            </td>
                            <td class="px-3 py-3">
                                <time
                                    :datetime="record.effective_at"
                                    :title="formatDateTime(record.effective_at)"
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
                                    {{ formatTime(record.effective_at) }}
                                </time>
                                <div
                                    class="text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        record.type === 'time_in'
                                            ? 'Time-in'
                                            : 'Time-out'
                                    }}
                                    · {{ formatShortDate(record.effective_at) }}
                                </div>
                                <div
                                    v-if="record.is_adjusted"
                                    class="text-xs text-sky-700 dark:text-sky-300"
                                >
                                    Recorded
                                    {{ formatDateTime(record.recorded_at) }}
                                </div>
                            </td>
                            <td class="px-3 py-3 wrap-anywhere">
                                {{ record.workplace?.name }}
                            </td>
                            <td class="px-3 py-3">
                                <GeofenceBadge
                                    :status="record.geofence_status"
                                />
                            </td>
                            <td
                                class="px-3 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                <span
                                    class="font-semibold"
                                    :class="{
                                        'text-rose-700 dark:text-rose-300':
                                            record.geofence_status ===
                                            'outside',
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
                                    <span class="sr-only">GPS accuracy </span
                                    >±{{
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
        </template>
    </div>
</template>
