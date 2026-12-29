<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, router, Link } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatMeters } from '@/lib/dtr';
import { map } from '@/routes/admin';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { index, show } from '@/routes/admin/attendance';
import { show as employeeProfile } from '@/routes/admin/employees';
import type { AttendanceRecord, Workplace } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Geofence Map', href: map() }] },
});

const props = defineProps<{
    counts: {
        within: number;
        outside: number;
        unverified: number;
        total: number;
        located: number;
    };
    workplaces: Workplace[];
    records: { data: AttendanceRecord[] };
    filters: { date_from: string; date_to: string; geofence_status?: string };
}>();

const filters = reactive({
    date_from: props.filters.date_from,
    date_to: props.filters.date_to,
    geofence_status: props.filters.geofence_status ?? '',
});

const { busy, error, retry, retryable } = useAutoFilters(
    map.url(),
    () => ({ ...filters }),
    { requireDates: true },
);

const points = computed(() =>
    props.records.data
        .filter(
            (record) => record.latitude !== null && record.longitude !== null,
        )
        .map((record) => ({
            id: record.id,
            latitude: record.latitude as number,
            longitude: record.longitude as number,
            status: record.geofence_status,
            simulated: record.is_simulated,
            label: `${record.transaction_number} · ${record.employee?.employee_code} · ${record.type_label} · ${formatMeters(record.distance_meters)}`,
        })),
);

function openRecord(id: number): void {
    router.visit(show.url(id));
}
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Geofence map" />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Geofence map
                </h1>
                <p class="text-sm text-muted-foreground">
                    Workplaces with their geofence radius and the positions
                    recorded at time-in / time-out.
                </p>
            </div>
            <div
                class="grid w-full grid-cols-2 items-center gap-3 rounded-xl border bg-card p-4 text-sm font-medium sm:grid-cols-3"
            >
                <label class="grid min-w-0 gap-1.5"
                    >From
                    <Input
                        v-model="filters.date_from"
                        type="date"
                        aria-label="From"
                    />
                </label>
                <label class="grid min-w-0 gap-1.5"
                    >To
                    <Input
                        v-model="filters.date_to"
                        type="date"
                        aria-label="To"
                    />
                </label>
                <label class="col-span-2 grid gap-1.5 sm:col-span-1"
                    >Geofence
                    <select
                        v-model="filters.geofence_status"
                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                        aria-label="Geofence status"
                    >
                        <option value="">All locations</option>
                        <option value="within">Within</option>
                        <option value="outside">Outside</option>
                        <option value="unverified">Unverified</option>
                    </select>
                </label>
                <FilterFeedback
                    :busy="busy"
                    :error="error"
                    :retryable="retryable"
                    @retry="retry"
                />
            </div>
        </div>
        <template v-if="!busy && !error"
            ><section class="space-y-1 text-sm">
                <h2 class="font-semibold">
                    {{ counts.total }} matching attendance
                    {{ counts.total === 1 ? 'record' : 'records' }}
                </h2>
                <p v-if="counts.located">
                    Showing
                    {{ counts.located > points.length ? 'the latest ' : ''
                    }}{{ points.length }} of {{ counts.located }} available
                    locations.
                </p>
                <p v-if="counts.total > counts.located">
                    {{ counts.total - counts.located }} without coordinates.
                    These records are included in the totals only.
                </p>
                <Link
                    class="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
                    :href="
                        index({ query: { ...filters, date_basis: 'recorded' } })
                    "
                    >View matching attendance records</Link
                >
            </section>

            <div
                class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-1.5"
                    ><span class="size-3 rounded-full bg-emerald-500" /> Within
                    ({{ counts.within }})</span
                >
                <span class="flex items-center gap-1.5"
                    ><span class="size-3 rounded-full bg-red-500" /> Outside ({{
                        counts.outside
                    }})</span
                >
                <span class="flex items-center gap-1.5"
                    ><span class="size-3 rounded-full bg-amber-500" />
                    Unverified ({{ counts.unverified }})</span
                >
                <span class="flex items-center gap-1.5"
                    ><span
                        class="size-3 rounded-full border-2 border-dashed border-violet-600"
                    />
                    Simulated</span
                >
                <span class="flex items-center gap-1.5"
                    ><span
                        class="size-3 rounded-full border-2 border-blue-600 bg-blue-500/10"
                    />
                    Geofence radius</span
                >
            </div>

            <GeofenceMap
                :workplaces="workplaces"
                :points="points"
                height-class="h-[60vh] min-h-[420px]"
                @select="openRecord"
            />

            <div class="overflow-x-auto rounded-xl border bg-card">
                <table
                    class="w-full table-fixed text-sm max-xl:block xl:min-w-[52rem] max-xl:[&_tbody]:block max-xl:[&_tbody_tr]:block max-xl:[&_tbody_tr]:p-3 max-xl:[&_td]:block max-xl:[&_td]:max-w-none max-xl:[&_td]:px-1! max-xl:[&_td]:py-1! max-xl:[&_td]:text-left max-xl:[&_td]:wrap-anywhere max-xl:[&_thead]:sr-only"
                >
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2 font-medium">Transaction</th>
                            <th class="w-[28%] px-3 py-2 font-medium">
                                Employee
                            </th>
                            <th class="px-3 py-2 font-medium">Server time</th>
                            <th class="px-3 py-2 font-medium">Geofence</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Distance
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="records.data.length === 0">
                            <td
                                colspan="5"
                                class="px-3 py-6 text-center text-muted-foreground"
                            >
                                No recorded positions in this period.
                            </td>
                        </tr>
                        <tr
                            v-for="record in records.data"
                            :key="record.id"
                            class="cursor-pointer hover:bg-muted/30"
                            @click="openRecord(record.id)"
                        >
                            <td class="px-3 py-2 font-mono">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Transaction</span
                                >
                                <Link
                                    :href="show(record.id)"
                                    @click.stop
                                    class="font-medium underline underline-offset-4 max-md:inline-flex max-md:min-h-11 max-md:items-center"
                                    >{{ record.transaction_number }}</Link
                                >
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Employee</span
                                >
                                <Link
                                    v-if="record.employee"
                                    @click.stop
                                    :href="employeeProfile(record.employee.id)"
                                    class="text-primary underline-offset-4 hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                                    ><EmployeeIdentity
                                        :name="record.employee.full_name"
                                        :office="
                                            record.employee.assigned_office
                                        "
                                /></Link>
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Server time</span
                                >
                                {{ formatDateTime(record.recorded_at) }}
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Geofence</span
                                >
                                <GeofenceBadge
                                    :status="record.geofence_status"
                                />
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Distance</span
                                >
                                {{ formatMeters(record.distance_meters) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
