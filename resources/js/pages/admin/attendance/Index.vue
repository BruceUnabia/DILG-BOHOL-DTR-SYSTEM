<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { reactive } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatMeters } from '@/lib/dtr';
import { index, show } from '@/routes/admin/attendance';
import { show as employeeProfile } from '@/routes/admin/employees';
import type { AttendanceRecord, ResourcePage } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Attendance', href: index() }] },
});

const props = defineProps<{
    records: ResourcePage<AttendanceRecord>;
    filters: Record<string, string | undefined>;
    workplaces: { id: number; name: string }[];
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    type: props.filters.type ?? '',
    geofence_status: props.filters.geofence_status ?? '',
    location_source: props.filters.location_source ?? '',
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
    <Head title="Attendance records" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Attendance records
            </h1>
            <p class="text-sm text-muted-foreground">
                Red = outside geofence, yellow = unverified location, green =
                within. Outside records are accepted and flagged, never
                rejected.
            </p>
        </div>

        <div
            class="flex flex-wrap items-end gap-2 rounded-xl border bg-card p-3"
        >
            <Input
                v-model="filters.search"
                placeholder="Search name, EMP code or DTR number"
                class="w-64"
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
                class="flex items-center gap-1 text-xs text-muted-foreground"
            >
                From
                <Input v-model="filters.date_from" type="date" class="w-36" />
            </label>
            <label
                class="flex items-center gap-1 text-xs text-muted-foreground"
            >
                To <Input v-model="filters.date_to" type="date" class="w-36" />
            </label>
            <Button variant="ghost" size="sm" @click="reset">Clear</Button>
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Transaction</th>
                        <th class="px-3 py-2 font-medium">Employee</th>
                        <th class="px-3 py-2 font-medium">Type</th>
                        <th class="px-3 py-2 font-medium">Server time</th>
                        <th class="px-3 py-2 font-medium">Workplace</th>
                        <th class="px-3 py-2 font-medium">Geofence</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Distance
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            GPS accuracy
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="records.data.length === 0">
                        <td
                            colspan="8"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No records match these filters.
                        </td>
                    </tr>
                    <tr
                        v-for="record in records.data"
                        :key="record.id"
                        class="hover:bg-muted/30"
                        :class="{
                            'bg-red-50/60 dark:bg-red-500/5':
                                record.geofence_status === 'outside',
                            'bg-amber-50/60 dark:bg-amber-500/5':
                                record.geofence_status === 'unverified',
                            'opacity-50': record.voided_at,
                        }"
                    >
                        <td class="px-3 py-2">
                            <Link
                                :href="show(record.id)"
                                class="font-mono text-primary hover:underline"
                                >{{ record.transaction_number }}</Link
                            >
                            <div
                                v-if="record.source === 'correction'"
                                class="text-[11px] text-muted-foreground"
                            >
                                via correction
                            </div>
                            <div
                                v-if="record.voided_at"
                                class="text-[11px] text-red-600"
                            >
                                voided
                            </div>
                        </td>
                        <td class="px-3 py-2">
                            <div>
                                <Link
                                    v-if="record.employee"
                                    :href="employeeProfile(record.employee.id)"
                                    class="text-primary underline-offset-4 hover:underline"
                                    >{{ record.employee.full_name }}</Link
                                >
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ record.employee?.employee_code }}
                            </div>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ record.type_label }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ formatDateTime(record.recorded_at) }}
                            <div
                                v-if="record.is_adjusted"
                                class="text-[11px] text-sky-700 dark:text-sky-300"
                            >
                                effective
                                {{ formatDateTime(record.effective_at) }}
                            </div>
                        </td>
                        <td class="px-3 py-2">{{ record.workplace?.name }}</td>
                        <td class="px-3 py-2">
                            <GeofenceBadge
                                :status="record.geofence_status"
                                :simulated="record.is_simulated"
                            />
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ formatMeters(record.distance_meters) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{
                                record.gps_accuracy_meters !== null
                                    ? `±${Math.round(record.gps_accuracy_meters)} m`
                                    : '—'
                            }}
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
