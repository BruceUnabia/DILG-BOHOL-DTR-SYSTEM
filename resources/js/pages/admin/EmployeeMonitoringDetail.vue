<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Camera, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import AttendancePhoto from '@/components/dtr/AttendancePhoto.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatDateTime, formatMeters } from '@/lib/dtr';
import { metrics, periodLabel } from '@/lib/employeeMonitoring';
import type {
    Counts,
    MonitoringFilters,
    MonitoredEmployee,
} from '@/lib/employeeMonitoring';
import { show as codeDetails } from '@/routes/admin/access-codes';
import { index as codeMonitoring } from '@/routes/admin/access-code-monitoring';
import { photo, show as attendance } from '@/routes/admin/attendance';
import { index as dtr } from '@/routes/admin/daily-time-record';
import { index, show } from '@/routes/admin/employee-monitoring';
import { show as profile } from '@/routes/admin/employees';
import type { AttendanceRecord, Paginated, ResourcePage } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employee Monitoring', href: index() }] },
});
type View =
    | 'overview'
    | 'issued'
    | 'used'
    | 'unused'
    | 'pending'
    | 'outside'
    | 'unverified'
    | 'corrections';
const props = defineProps<{
    filters: MonitoringFilters;
    employee: MonitoredEmployee & { position: string | null };
    counts: Counts;
    previous: Counts | null;
    view: View;
    periodEnd: string;
    previousLabel: string;
    codes: Paginated<{
        id: number;
        reason: string;
        workplace: string;
        requested: string;
        issued: string | null;
        reviewer: string | null;
        status: string;
        used: string | null;
        expires: string | null;
        punch: number | null;
        code_id: number | null;
    }> | null;
    locations: ResourcePage<AttendanceRecord> | null;
    corrections: Paginated<{
        id: number;
        type: string;
        reason: string;
        original: string | null;
        corrected: string | null;
        end: string | null;
        voided: boolean;
        record: number | null;
        approved: string | null;
        reviewer: string | null;
    }> | null;
}>();
const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'issued', label: 'Access codes' },
    { key: 'outside', label: 'Location exceptions' },
    { key: 'corrections', label: 'Corrections' },
] as const;

const selectedTab = computed(() =>
    props.codes ? 'issued' : props.locations ? 'outside' : props.view,
);
const page = computed(
    () => props.codes ?? props.locations?.meta ?? props.corrections,
);
const preview = ref<number | null>(null);
const codeViews = computed(
    () =>
        [
            { key: 'issued', label: 'Issued', count: props.counts.issued },
            { key: 'used', label: 'Used', count: props.counts.used },
            {
                key: 'unused',
                label: 'Unused',
                count: props.counts.issued - props.counts.used,
            },
            { key: 'pending', label: 'Pending requests', count: null },
        ] as const,
);
const locationViews = computed(
    () =>
        [
            {
                key: 'outside',
                label: 'Outside coverage',
                count: props.counts.outside,
            },
            {
                key: 'unverified',
                label: 'Unverified GPS',
                count: props.counts.unverified,
            },
        ] as const,
);

function detail(view: View) {
    return show(props.employee.id, { query: { ...props.filters, view } });
}
function changeMonth(event: Event): void {
    const month = (event.target as HTMLInputElement).value;
    if (month) {
        router.visit(
            show(props.employee.id, {
                query: {
                    ...props.filters,
                    date_from: undefined,
                    date_to: undefined,
                    month,
                    view: props.view,
                    page: undefined,
                },
            }),
        );
    }
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl min-w-0 space-y-5 p-4 md:p-6">
        <Head :title="employee.name + ' · Employee Monitoring'" />
        <Link
            :href="index({ query: { ...filters } })"
            class="inline-flex min-h-11 w-fit items-center gap-2 text-sm text-muted-foreground hover:text-primary"
            ><ArrowLeft class="size-4" /> All employees</Link
        >
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0 space-y-1 wrap-anywhere">
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ employee.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ employee.code }} ·
                    {{ employee.workplace ?? 'Unassigned' }}
                    <span v-if="employee.position">
                        · {{ employee.position }}</span
                    >
                    <span v-if="!employee.active"> · Inactive</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button as-child variant="outline"
                    ><Link :href="profile(employee.id)"
                        ><UserRound /> Profile</Link
                    ></Button
                >
                <Button as-child
                    ><Link
                        :href="
                            dtr({
                                query: {
                                    employee_id: employee.id,
                                    date_from:
                                        filters.date_from ??
                                        filters.month + '-01',
                                    date_to: periodEnd,
                                },
                            })
                        "
                        ><CalendarDays /> View DTR</Link
                    ></Button
                >
            </div>
        </header>
        <div
            class="flex flex-wrap items-end justify-between gap-x-5 gap-y-2 border-b"
        >
            <nav
                aria-label="Monitoring sections"
                class="flex flex-wrap gap-x-5 text-sm"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.key"
                    :href="detail(tab.key)"
                    :aria-current="selectedTab === tab.key ? 'page' : undefined"
                    class="border-b-2 py-3 font-medium"
                    :class="
                        selectedTab === tab.key
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    >{{ tab.label }}</Link
                >
            </nav>
            <Link
                v-if="filters.date_from"
                class="pb-3 text-sm text-primary underline"
                :href="index({ query: { ...filters } })"
                >{{ periodLabel(filters) }}</Link
            >
            <input
                v-else
                type="month"
                aria-label="Reporting month"
                :value="filters.month"
                class="mb-2 min-h-11 min-w-0 rounded-md border bg-background px-2 py-1.5 text-sm"
                @change="changeMonth"
            />
        </div>

        <section v-if="previous" class="space-y-3">
            <h2 class="font-semibold">
                {{
                    filters.date_from
                        ? 'Period comparison'
                        : 'Monthly comparison'
                }}
            </h2>
            <table
                class="w-full text-sm tabular-nums max-sm:block max-sm:[&_tbody]:block max-sm:[&_td]:flex max-sm:[&_td]:flex-col max-sm:[&_td]:items-center max-sm:[&_td]:justify-between max-sm:[&_td]:p-1 max-sm:[&_thead]:sr-only max-sm:[&_tr]:grid max-sm:[&_tr]:grid-cols-3"
            >
                <thead
                    class="border-b bg-muted/60 text-xs text-muted-foreground"
                >
                    <tr class="[&>th]:p-3">
                        <th scope="col" class="text-left">Activity</th>
                        <th scope="col">{{ periodLabel(filters) }}</th>
                        <th scope="col">{{ previousLabel }}</th>
                        <th scope="col">Change</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="metric in metrics"
                        :key="metric.key"
                        class="text-center hover:bg-muted/30"
                    >
                        <th
                            scope="row"
                            class="p-2 text-left font-medium max-sm:col-span-3"
                        >
                            <Link
                                :href="detail(metric.view)"
                                class="inline-flex min-h-11 items-center hover:underline"
                                >{{ metric.label }}</Link
                            >
                        </th>
                        <td>
                            <span
                                class="text-xs text-muted-foreground sm:hidden"
                                >{{ periodLabel(filters) }}</span
                            ><Link
                                :href="detail(metric.view)"
                                class="inline-grid min-h-12 min-w-11 place-items-center font-semibold text-primary hover:underline"
                                >{{ counts[metric.key] }}</Link
                            >
                        </td>
                        <td>
                            <span
                                class="text-xs text-muted-foreground sm:hidden"
                                >{{ previousLabel }}</span
                            ><span class="grid min-h-12 place-items-center">{{
                                previous[metric.key]
                            }}</span>
                        </td>
                        <td class="text-muted-foreground">
                            <span class="text-xs sm:hidden">Change</span
                            ><span class="grid min-h-12 place-items-center"
                                >{{
                                    counts[metric.key] > previous[metric.key]
                                        ? '+'
                                        : ''
                                }}{{
                                    counts[metric.key] - previous[metric.key]
                                }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="text-xs leading-relaxed text-muted-foreground">
                Each completed correction counts once, even if it changes
                multiple entries. Dates follow the affected DTR workday. Code
                usage refers to codes issued in the selected period.
            </p>
        </section>

        <nav
            v-if="codes || locations"
            aria-label="Filter records"
            class="flex flex-wrap gap-2"
        >
            <Button
                v-for="item in codes ? codeViews : locationViews"
                :key="item.key"
                as-child
                :variant="view === item.key ? 'secondary' : 'ghost'"
                :class="{ 'ring-1 ring-primary': view === item.key }"
                size="sm"
            >
                <Link
                    :href="detail(item.key)"
                    :aria-current="view === item.key ? 'page' : undefined"
                    >{{ item.label }}
                    <span v-if="item.count !== null" class="tabular-nums">{{
                        item.count
                    }}</span></Link
                >
            </Button>
        </nav>

        <section v-if="codes" class="space-y-3">
            <Link
                class="inline-block text-sm font-medium text-primary underline"
                :href="
                    codeMonitoring({
                        query: {
                            employee_id: employee.id,
                            date_from:
                                filters.date_from ?? filters.month + '-01',
                            date_to: periodEnd,
                        },
                    })
                "
                >Monitor all requests by request date</Link
            >
            <p class="text-sm text-muted-foreground">
                {{
                    view === 'pending'
                        ? 'Pending requests submitted in this period.'
                        : 'Codes issued in this period, with their current status. A redeemed code may have no recorded attendance.'
                }}
            </p>
            <div v-if="codes.total" class="overflow-x-auto">
                <table
                    class="w-full text-left text-sm max-xl:block xl:min-w-[740px] max-xl:[&_tbody]:block max-xl:[&_tbody_tr]:block max-xl:[&_tbody_tr]:p-3 max-xl:[&_td]:block max-xl:[&_td]:max-w-none max-xl:[&_td]:px-1! max-xl:[&_td]:py-1! max-xl:[&_td]:text-left max-xl:[&_td]:wrap-anywhere max-xl:[&_thead]:sr-only"
                >
                    <thead
                        class="border-b bg-muted/60 text-xs text-muted-foreground"
                    >
                        <tr class="[&>th]:p-3">
                            <th>Request</th>
                            <th>Approved by</th>
                            <th>Status</th>
                            <th>Attendance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="code in codes.data"
                            :key="code.id"
                            class="align-top [&>td]:p-3"
                        >
                            <td class="max-w-xs space-y-1 wrap-anywhere">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Request</span
                                >
                                <Link
                                    v-if="code.code_id"
                                    :href="codeDetails(code.code_id)"
                                    class="font-medium text-primary underline"
                                    >#{{ code.id }} · {{ code.workplace }}</Link
                                >
                                <strong v-else
                                    >#{{ code.id }} ·
                                    {{ code.workplace }}</strong
                                >
                                <p class="text-xs text-muted-foreground">
                                    {{ formatDateTime(code.requested) }}
                                </p>
                                <p>{{ code.reason }}</p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Approved by</span
                                >
                                {{ code.reviewer ?? '—' }}
                                <p
                                    v-if="code.issued"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ formatDateTime(code.issued) }}
                                </p>
                            </td>
                            <td class="space-y-1">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Status</span
                                >
                                <StatusBadge
                                    :tone="
                                        code.status === 'used'
                                            ? 'blue'
                                            : code.status === 'approved'
                                              ? 'green'
                                              : 'gray'
                                    "
                                    :label="
                                        code.status === 'approved'
                                            ? 'Unused'
                                            : code.status
                                    "
                                    class="capitalize"
                                />
                                <p v-if="code.used" class="text-xs">
                                    Used {{ formatDateTime(code.used) }}
                                </p>
                                <p
                                    v-if="code.expires"
                                    class="text-xs text-muted-foreground"
                                >
                                    Expiry {{ formatDateTime(code.expires) }}
                                </p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Attendance</span
                                >
                                <Link
                                    v-if="code.punch"
                                    :href="attendance(code.punch)"
                                    class="text-primary underline"
                                    >View attendance</Link
                                ><span v-else class="text-muted-foreground"
                                    >No attendance recorded</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="locations" class="space-y-3">
            <p class="text-sm text-muted-foreground">
                {{
                    view === 'outside'
                        ? counts.outside +
                          ' GPS entries outside the assigned radius across ' +
                          counts.outside_days +
                          ' DTR days.'
                        : 'Scans without a verified location. These are excluded from outside coverage totals.'
                }}
            </p>
            <div v-if="locations.meta.total" class="overflow-x-auto">
                <table
                    class="w-full text-left text-sm max-xl:block xl:min-w-[610px] max-xl:[&_tbody]:block max-xl:[&_tbody_tr]:block max-xl:[&_tbody_tr]:p-3 max-xl:[&_td]:block max-xl:[&_td]:max-w-none max-xl:[&_td]:px-1! max-xl:[&_td]:py-1! max-xl:[&_td]:text-left max-xl:[&_td]:wrap-anywhere max-xl:[&_thead]:sr-only"
                >
                    <thead
                        class="border-b bg-muted/60 text-xs text-muted-foreground"
                    >
                        <tr class="[&>th]:p-3">
                            <th>DTR time</th>
                            <th>Workplace</th>
                            <th>Distance / radius</th>
                            <th>Photo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="record in locations.data"
                            :key="record.id"
                            class="[&>td]:p-3"
                        >
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >DTR time</span
                                >
                                <Link
                                    :href="attendance(record.id)"
                                    class="font-medium text-primary underline"
                                    ><Link
                                        :href="show(record.id)"
                                        @click.stop
                                        class="font-medium underline underline-offset-4"
                                        >{{ record.transaction_number }}</Link
                                    ></Link
                                >
                                · {{ record.type_label }}
                                <p class="text-xs">
                                    {{ formatDateTime(record.effective_at) }}
                                </p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Workplace</span
                                >
                                {{ record.workplace?.name }}
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        view === 'outside'
                                            ? 'Outside coverage'
                                            : 'Unverified'
                                    }}
                                </p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Distance / radius</span
                                >
                                {{ formatMeters(record.distance_meters) }} /
                                {{
                                    formatMeters(record.geofence_radius_meters)
                                }}
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Photo</span
                                >
                                <Dialog
                                    v-if="
                                        record.photo_location &&
                                        record.photo_location !== 'No photo'
                                    "
                                    @update:open="
                                        preview = $event ? record.id : null
                                    "
                                >
                                    <DialogTrigger as-child
                                        ><Button variant="outline" size="sm"
                                            ><Camera /> View photo</Button
                                        ></DialogTrigger
                                    >
                                    <DialogContent
                                        class="max-h-[90svh] overflow-y-auto"
                                    >
                                        <DialogTitle>{{
                                            record.transaction_number
                                        }}</DialogTitle>
                                        <DialogDescription
                                            >{{ employee.name }} ·
                                            {{
                                                formatDateTime(
                                                    record.recorded_at,
                                                )
                                            }}</DialogDescription
                                        >
                                        <AttendancePhoto
                                            v-if="preview === record.id"
                                            :url="photo.url(record.id)"
                                        />
                                    </DialogContent>
                                </Dialog>
                                <span v-else class="text-muted-foreground"
                                    >No photo</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="corrections" class="space-y-3">
            <p class="text-sm text-muted-foreground">
                Approved requests affecting {{ periodLabel(filters) }},
                including decisions made in a later month.
            </p>
            <div v-if="corrections.total" class="overflow-x-auto">
                <table
                    class="w-full text-left text-sm max-xl:block xl:min-w-[690px] max-xl:[&_tbody]:block max-xl:[&_tbody_tr]:block max-xl:[&_tbody_tr]:p-3 max-xl:[&_td]:block max-xl:[&_td]:max-w-none max-xl:[&_td]:px-1! max-xl:[&_td]:py-1! max-xl:[&_td]:text-left max-xl:[&_td]:wrap-anywhere max-xl:[&_thead]:sr-only"
                >
                    <thead
                        class="border-b bg-muted/60 text-xs text-muted-foreground"
                    >
                        <tr class="[&>th]:p-3">
                            <th>Correction</th>
                            <th>Original time</th>
                            <th>Approved change</th>
                            <th>Approved by</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="item in corrections.data"
                            :key="item.id"
                            class="align-top [&>td]:p-3"
                        >
                            <td class="max-w-xs wrap-anywhere">
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Correction</span
                                >
                                <Link
                                    v-if="item.record"
                                    :href="attendance(item.record)"
                                    class="font-medium text-primary underline"
                                    >{{ item.type }}</Link
                                ><strong v-else>{{ item.type }}</strong>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ item.reason }}
                                </p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Original time</span
                                >{{ formatDateTime(item.original) }}
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Approved change</span
                                >
                                {{
                                    item.voided
                                        ? 'Duplicate voided'
                                        : formatDateTime(item.corrected)
                                }}
                                <p v-if="item.end">
                                    {{ formatDateTime(item.end) }}
                                </p>
                            </td>
                            <td>
                                <span
                                    class="block text-xs font-medium text-muted-foreground xl:hidden"
                                    >Approved by</span
                                >
                                {{ item.reviewer ?? '—' }}
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ formatDateTime(item.approved) }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <template v-if="page">
            <p
                v-if="!page.total"
                class="border-y py-10 text-center text-sm text-muted-foreground"
            >
                No matching records for {{ periodLabel(filters) }}.
            </p>
            <PaginationLinks
                :links="page.links"
                :from="page.from"
                :to="page.to"
                :total="page.total"
            />
        </template>
    </div>
</template>
