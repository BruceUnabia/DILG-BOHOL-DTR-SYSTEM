<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    Search,
    SlidersHorizontal,
    X,
    RotateCcw,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import AttendancePhoto from '@/components/dtr/AttendancePhoto.vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequesterAvatar from '@/components/dtr/RequesterAvatar.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { formatDateTime, formatShortDate, formatTime } from '@/lib/dtr';
import { index, show } from '@/routes/admin/access-code-monitoring';
import { photo, show as attendance } from '@/routes/admin/attendance';
import { show as employeeReport } from '@/routes/admin/employee-monitoring';
import type { GeofenceStatus, Paginated } from '@/types/dtr';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Access Code Monitoring', href: index() }],
    },
});
const tabs = {
    history: 'Requests',
    employees: 'Employees',
    workplaces: 'Workplaces',
};
const labels = {
    total: 'Requests',
    issued: 'Issued',
    pending: 'Pending',
    active: 'Active',
    used: 'Used',
    expired: 'Expired',
    revoked: 'Revoked',
    rejected: 'Rejected',
};
const tones = {
    pending: 'yellow',
    active: 'green',
    used: 'blue',
    expired: 'gray',
    revoked: 'red',
    rejected: 'red',
} as const;
const outcomes = {
    recorded: 'Attendance recorded',
    no_punch: 'Used without attendance',
    unused: 'Unused issued code',
};
type Tab = keyof typeof tabs;
type Counts = Record<keyof typeof labels | 'requesters', number>;
type Ticket = {
    id: number;
    employee_id: number;
    full_name: string;
    employee_code: string;
    assigned_office: string | null;
    avatar: string | null;
    workplace: string;
    created_at: string;
    reviewer: string | null;
    code_status: keyof typeof tones;
};
type Group = Counts & {
    employee_id?: number;
    workplace_id?: number;
    employee_code?: string;
    assigned_office?: string | null;
    full_name?: string;
    workplace?: string;
};
type Filters = {
    tab: Tab;
    sort: string;
    direction: 'asc' | 'desc';
    page?: number | string;
    search?: string;
    employee_id?: string | number;
    workplace_id?: string | number;
    reviewer_id?: string | number;
    status?: string;
    outcome?: keyof typeof outcomes;
    date_from: string;
    date_to: string;
};
const props = defineProps<{
    filters: Filters;
    summary: Counts;
    statusTotals: Counts | null;
    results: Paginated<(Ticket & { punch_id: number | null }) | Group>;
    detail:
        | null
        | (Ticket & {
              reviewed_at: string | null;
              used_at: string | null;
              expires_at: string | null;
              revoked_at: string | null;
              reason?: string;
              notes?: string | null;
              attendance: null | {
                  id: number;
                  transaction: string;
                  type: string;
                  time: string;
                  geofence: GeofenceStatus;
                  simulated: boolean;
                  has_photo: boolean;
              };
          });
    periods: { label: string; from: string; to: string }[];
    employees: { id: number; full_name: string; employee_code: string }[];
    workplaces: { id: number; name: string }[];
    reviewers: { id: number; name: string }[];
}>();
const hr = usePage().props.auth.isHumanResources;
const form = reactive({ ...props.filters, search: props.filters.search ?? '' });
const expanded = ref(false);
const compactMetrics = ['total', 'pending', 'active', 'used'] as const;
const showAll = ref(
    ['issued', 'expired', 'revoked', 'rejected'].includes(form.sort),
);
const period = ref(
    props.periods.find(
        (p) => p.from === form.date_from && p.to === form.date_to,
    )?.label ?? 'Custom',
);
const { busy, error, retry, retryable } = useAutoFilters(
    index.url(),
    () => ({ ...form, search: form.search.trim() }),
    {
        requireDates: true,
        only: ['filters', 'results', 'summary', 'statusTotals', 'detail'],
    },
);
const totals = computed(() => props.statusTotals ?? props.summary);
const extraFilters = computed(
    () =>
        [
            {
                key: 'workplace_id',
                label: props.workplaces.find(
                    (place) => place.id === Number(form.workplace_id),
                )?.name,
            },
            {
                key: 'employee_id',
                label: props.employees.find(
                    (item) => item.id === Number(form.employee_id),
                )?.full_name,
            },
            {
                key: 'reviewer_id',
                label: props.reviewers.find(
                    (item) => item.id === Number(form.reviewer_id),
                )?.name,
            },
            { key: 'outcome', label: form.outcome && outcomes[form.outcome] },
        ] as const,
);
const selectedExtras = computed(() =>
    extraFilters.value.filter((item) => item.label),
);
const hasFilters = computed(() =>
    Boolean(
        form.search ||
        form.status ||
        selectedExtras.value.length ||
        period.value !== 'This month' ||
        error.value,
    ),
);
const resetUrl = computed(() => index({ query: { tab: form.tab } }));
const historyColumns = {
    full_name: 'Employee',
    workplace: 'Requested site',
    created_at: 'Requested',
    reviewer: 'Reviewed by',
    code_status: 'Status',
};
const metrics = computed(() =>
    showAll.value
        ? (Object.keys(labels) as (keyof typeof labels)[])
        : compactMetrics,
);
const columns = computed<Record<string, string>>(() => {
    if (props.filters.tab === 'history') {
        return {
            full_name: 'Employee',
            reviewer: 'Reviewed by',
            created_at: 'Requested',
            code_status: 'Status',
        };
    }
    const grouped: Record<string, string> =
        props.filters.tab === 'employees'
            ? { full_name: 'Employee' }
            : { workplace: 'Workplace', requesters: 'Employees' };
    for (const key of metrics.value) grouped[key] = labels[key];
    return grouped;
});
function requestLink(id: number) {
    return show(id, {
        query: { ...props.filters, page: props.results.current_page },
    });
}
const control =
    'h-10 min-w-0 w-full rounded-md border border-input bg-background px-2 font-normal shadow-xs focus-visible:ring-2 focus-visible:ring-ring';
function setPeriod(): void {
    const dates = props.periods.find((p) => p.label === period.value);
    if (dates) {
        form.date_from = dates.from;
        form.date_to = dates.to;
    }
}
function filtered(changes: Partial<Filters>) {
    return index({
        query: {
            ...(error.value ? props.filters : form),
            page: undefined,
            ...changes,
        },
    });
}
function viewTab(tab: Tab, changes: Partial<Filters> = {}) {
    return filtered({ tab, sort: undefined, direction: undefined, ...changes });
}
function sort(key: string) {
    const first = [
        'full_name',
        'workplace',
        'reviewer',
        'code_status',
    ].includes(key)
        ? 'asc'
        : 'desc';
    return filtered({
        sort: key,
        direction:
            props.filters.sort === key
                ? props.filters.direction === 'asc'
                    ? 'desc'
                    : 'asc'
                : first,
    });
}
function drill(group: Group, metric?: keyof typeof labels) {
    return viewTab('history', {
        ...(group.employee_id
            ? { employee_id: group.employee_id }
            : { workplace_id: group.workplace_id }),
        status:
            !metric ||
            metric === 'total' ||
            (metric === 'issued' && props.filters.status)
                ? props.filters.status
                : metric,
    });
}
function closeDetail(open: boolean): void {
    if (!open)
        router.visit(index({ query: { ...props.filters } }), {
            replace: true,
            preserveScroll: true,
            preserveState: true,
        });
}
</script>

<template>
    <div class="min-w-0 space-y-5 p-4 md:p-6">
        <Head title="Access Code Monitoring" />
        <header
            class="flex min-h-10 flex-wrap items-center justify-between gap-2"
        >
            <h1 class="text-xl font-semibold tracking-tight">
                Access Code Monitoring
            </h1>
            <Button
                type="button"
                variant="outline"
                class="h-10 cursor-pointer max-sm:w-10"
                title="Clear filters"
                :disabled="!hasFilters"
                @click="
                    router.visit(resetUrl, {
                        preserveScroll: true,
                        replace: true,
                    })
                "
            >
                <RotateCcw aria-hidden="true" /><span class="max-sm:sr-only"
                    >Clear filters</span
                >
            </Button>
        </header>
        <section
            aria-label="Request filters"
            class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border bg-card p-4 text-sm font-medium [&_label]:grid [&_label]:min-w-0 [&_label]:grid-cols-1 [&_label]:gap-1.5"
        >
            <div
                class="grid grid-cols-2 items-end gap-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
            >
                <label class="col-span-full sm:col-auto"
                    >Search
                    <span class="relative">
                        <Search
                            aria-hidden="true"
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="form.search"
                            name="search"
                            type="search"
                            maxlength="100"
                            placeholder="Name, code or request #"
                            aria-label="Search by name, employee code or request number"
                            class="h-10 pl-9 font-normal"
                        />
                    </span>
                </label>
                <label
                    >Status
                    <select
                        name="status"
                        v-model="form.status"
                        :class="control"
                    >
                        <option :value="undefined">
                            All
                            {{ busy || error ? '' : '(' + totals.total + ')' }}
                        </option>
                        <option
                            v-for="(_, key) in tones"
                            :key="key"
                            :value="key"
                        >
                            {{ labels[key] }}
                            {{ busy || error ? '' : '(' + totals[key] + ')' }}
                        </option>
                        <option value="issued">
                            Issued
                            {{ busy || error ? '' : '(' + totals.issued + ')' }}
                        </option>
                    </select>
                </label>
                <label
                    >Request date
                    <select
                        name="period"
                        v-model="period"
                        :class="control"
                        @change="setPeriod"
                    >
                        <option v-for="p in periods" :key="p.label">
                            {{ p.label }}
                        </option>
                        <option>Custom</option>
                    </select>
                </label>
                <Button
                    type="button"
                    variant="outline"
                    class="col-span-full h-10 cursor-pointer text-primary sm:col-auto"
                    aria-controls="extra-filters"
                    :aria-expanded="expanded"
                    @click="expanded = !expanded"
                >
                    <SlidersHorizontal aria-hidden="true" />{{
                        expanded ? 'Fewer filters' : 'More filters'
                    }}
                    <span
                        v-if="selectedExtras.length"
                        class="rounded-full bg-primary px-1.5 text-xs text-primary-foreground"
                        >{{ selectedExtras.length }}</span
                    >
                </Button>
            </div>
            <div v-if="period === 'Custom'" class="grid gap-3 sm:grid-cols-2">
                <label
                    >From<Input
                        name="date_from"
                        type="date"
                        v-model="form.date_from"
                        required
                /></label>
                <label
                    >Through<Input
                        name="date_to"
                        type="date"
                        v-model="form.date_to"
                        :min="form.date_from"
                        required
                /></label>
            </div>
            <div
                v-show="expanded"
                id="extra-filters"
                class="grid gap-3 border-t pt-3 sm:grid-cols-2 xl:grid-cols-4"
            >
                <label
                    >Requested site
                    <select
                        name="workplace_id"
                        v-model="form.workplace_id"
                        :class="control"
                    >
                        <option :value="undefined">All workplaces</option>
                        <option
                            v-for="place in workplaces"
                            :key="place.id"
                            :value="place.id"
                        >
                            {{ place.name }}
                        </option>
                    </select>
                </label>
                <label
                    >Employee
                    <select
                        name="employee_id"
                        v-model="form.employee_id"
                        :class="control"
                    >
                        <option :value="undefined">All employees</option>
                        <option
                            v-for="item in employees"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.full_name }} ({{ item.employee_code }})
                        </option>
                    </select>
                </label>
                <label
                    >Reviewed by
                    <select
                        name="reviewer_id"
                        v-model="form.reviewer_id"
                        :class="control"
                    >
                        <option :value="undefined">All reviewers</option>
                        <option
                            v-for="item in reviewers"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
                <label
                    >Attendance result
                    <select
                        name="outcome"
                        v-model="form.outcome"
                        :class="control"
                    >
                        <option :value="undefined">All results</option>
                        <option
                            v-for="(label, key) in outcomes"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                </label>
                <div
                    :class="{ 'xl:hidden': filters.tab !== 'history' }"
                    class="flex items-end gap-2 sm:col-span-full sm:max-w-md"
                >
                    <label class="flex-1"
                        >Sort by
                        <select
                            name="sort"
                            v-model="form.sort"
                            :class="control"
                        >
                            <option
                                v-for="(title, key) in filters.tab === 'history'
                                    ? historyColumns
                                    : columns"
                                :key="key"
                                :value="key"
                            >
                                {{ title }}
                            </option>
                        </select>
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        @click="
                            form.direction =
                                form.direction === 'asc' ? 'desc' : 'asc'
                        "
                    >
                        <ArrowUp v-if="form.direction === 'asc'" /><ArrowDown
                            v-else
                        />
                        {{
                            form.direction === 'asc'
                                ? 'Ascending'
                                : 'Descending'
                        }}
                    </Button>
                </div>
            </div>
            <div
                v-if="!expanded && selectedExtras.length"
                class="flex flex-wrap gap-2"
            >
                <button
                    v-for="item in selectedExtras"
                    :key="item.key"
                    type="button"
                    class="inline-flex min-h-8 items-center gap-2 rounded-full bg-secondary px-3 text-xs text-secondary-foreground hover:bg-muted"
                    :aria-label="'Remove ' + item.label"
                    @click="form[item.key] = undefined"
                >
                    {{ item.key === 'reviewer_id' ? 'Reviewed by ' : ''
                    }}{{ item.label }} <X class="size-3.5" />
                </button>
            </div>
            <FilterFeedback
                :busy="busy"
                :error="error"
                :retryable="retryable"
                @retry="retry"
            />
        </section>
        <template v-if="!busy && !error"
            ><div class="flex flex-wrap items-center justify-between gap-2">
                <nav
                    class="flex max-w-full rounded-lg border bg-muted p-1 text-xs font-medium sm:text-sm"
                    aria-label="Monitoring views"
                >
                    <Link
                        v-for="(label, key) in tabs"
                        :key="key"
                        :href="viewTab(key)"
                        preserve-scroll
                        :aria-current="filters.tab === key ? 'page' : undefined"
                        class="inline-flex min-h-11 items-center justify-center rounded-md px-2 py-2 text-muted-foreground hover:text-foreground aria-[current=page]:bg-card aria-[current=page]:text-primary aria-[current=page]:shadow-sm sm:px-4"
                    >
                        {{ label }}
                    </Link>
                </nav>
                <div class="flex flex-wrap items-center gap-3">
                    <p
                        role="status"
                        class="flex items-center gap-2 text-sm text-muted-foreground tabular-nums"
                    >
                        {{ summary.total }}
                        {{ summary.total === 1 ? 'request' : 'requests' }}
                        &middot;
                        {{ summary.requesters }}
                        {{
                            summary.requesters === 1 ? 'employee' : 'employees'
                        }}
                    </p>
                    <Button
                        v-if="filters.tab !== 'history'"
                        variant="outline"
                        size="sm"
                        :aria-pressed="showAll"
                        @click="showAll = !showAll"
                    >
                        {{ showAll ? 'Fewer columns' : 'All columns' }}
                    </Button>
                </div>
            </div>
            <div
                v-if="results.total"
                class="overflow-x-auto rounded-xl border bg-card"
                :aria-busy="busy"
                role="region"
                tabindex="0"
                aria-label="Access code records"
            >
                <table
                    class="w-full text-left text-sm wrap-anywhere tabular-nums"
                    :class="
                        filters.tab === 'history'
                            ? 'block lg:table lg:table-fixed'
                            : 'max-xl:block xl:table-fixed'
                    "
                >
                    <thead
                        class="border-b bg-muted text-xs text-muted-foreground"
                        :class="
                            filters.tab === 'history'
                                ? 'max-lg:hidden'
                                : 'max-xl:hidden'
                        "
                    >
                        <tr>
                            <th
                                v-for="(title, key) in columns"
                                :key="key"
                                scope="col"
                                :aria-sort="
                                    filters.sort === key
                                        ? filters.direction === 'asc'
                                            ? 'ascending'
                                            : 'descending'
                                        : 'none'
                                "
                                :class="
                                    key === Object.keys(columns)[0]
                                        ? 'sticky left-0 z-10 w-40 bg-muted sm:w-56'
                                        : ''
                                "
                            >
                                <Link
                                    :href="sort(String(key))"
                                    preserve-scroll
                                    class="flex min-h-11 max-w-full items-center gap-1 px-2 hover:text-primary"
                                    :class="{
                                        'justify-center':
                                            filters.tab !== 'history' &&
                                            key !== Object.keys(columns)[0],
                                    }"
                                >
                                    {{ title
                                    }}<component
                                        v-if="filters.sort === key"
                                        :is="
                                            filters.direction === 'asc'
                                                ? ArrowUp
                                                : ArrowDown
                                        "
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </th>
                            <th
                                v-if="filters.tab === 'history'"
                                class="w-24 px-3 text-right"
                            >
                                Details
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        class="divide-y"
                        :class="
                            filters.tab === 'history'
                                ? 'max-lg:block'
                                : 'max-xl:block'
                        "
                    >
                        <tr
                            v-for="row in results.data"
                            :key="
                                'id' in row
                                    ? row.id
                                    : (row.employee_id ?? row.workplace_id)
                            "
                            class="group hover:bg-muted/40 lg:[&>td]:p-3"
                            :class="
                                'id' in row
                                    ? 'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 p-3 lg:table-row'
                                    : 'max-xl:grid max-xl:grid-cols-2 max-xl:items-stretch max-xl:gap-2 max-xl:p-3 sm:max-xl:grid-cols-3 max-xl:[&>td]:rounded-lg max-xl:[&>td]:bg-muted/50 max-xl:[&>td]:p-2'
                            "
                        >
                            <template v-if="'id' in row">
                                <th
                                    scope="row"
                                    class="min-w-0 font-normal lg:px-3 lg:py-3"
                                >
                                    <div
                                        class="flex items-center gap-2 lg:w-full"
                                    >
                                        <RequesterAvatar
                                            :src="row.avatar"
                                            :name="row.full_name"
                                        />
                                        <Link
                                            :href="requestLink(row.id)"
                                            preserve-scroll
                                            class="flex min-h-11 min-w-0 items-center wrap-anywhere hover:underline"
                                        >
                                            <EmployeeIdentity
                                                :name="row.full_name"
                                                :office="row.assigned_office"
                                            />
                                            <span
                                                v-if="
                                                    row.workplace !==
                                                    row.assigned_office
                                                "
                                                class="block text-xs text-muted-foreground"
                                                >Requested at
                                                {{ row.workplace }}</span
                                            >
                                        </Link>
                                    </div>
                                </th>
                                <td class="hidden lg:table-cell">
                                    {{ row.reviewer ?? '\u2014' }}
                                </td>
                                <td class="text-sm">
                                    <time
                                        :datetime="row.created_at"
                                        :title="formatDateTime(row.created_at)"
                                        >{{
                                            formatShortDate(row.created_at)
                                        }}</time
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            formatTime(row.created_at)
                                        }}
                                        &middot; #{{ row.id }}</span
                                    >
                                </td>
                                <td
                                    class="max-lg:col-start-2 max-lg:row-start-1 max-lg:text-right"
                                >
                                    <StatusBadge
                                        :tone="tones[row.code_status]"
                                        :label="labels[row.code_status]"
                                    />
                                    <Link
                                        v-if="row.punch_id"
                                        :href="attendance(row.punch_id)"
                                        class="mt-1 block text-xs text-primary underline underline-offset-2"
                                        >Attendance</Link
                                    >
                                    <span
                                        v-else-if="row.code_status === 'used'"
                                        class="mt-1 block text-xs text-amber-800 dark:text-amber-300"
                                        >No linked entry</span
                                    >
                                </td>
                                <td class="text-right">
                                    <Button
                                        as-child
                                        size="sm"
                                        variant="outline"
                                        class="text-primary"
                                    >
                                        <Link
                                            :href="requestLink(row.id)"
                                            preserve-scroll
                                            :aria-label="
                                                'View request #' +
                                                row.id +
                                                ' for ' +
                                                row.full_name
                                            "
                                            >View<ChevronRight
                                                aria-hidden="true"
                                        /></Link>
                                    </Button>
                                </td>
                            </template>
                            <template v-else>
                                <th
                                    scope="row"
                                    class="group-hover:bg-muted max-xl:col-span-full xl:sticky xl:left-0 xl:border-r xl:bg-background xl:px-3 xl:py-3"
                                >
                                    <Link
                                        :href="drill(row)"
                                        class="flex min-h-11 min-w-32 items-center justify-between gap-1 text-primary hover:underline"
                                        ><EmployeeIdentity
                                            v-if="row.full_name"
                                            :name="row.full_name"
                                            :office="
                                                row.assigned_office
                                            " /><span v-else>{{
                                            row.workplace
                                        }}</span
                                        ><ChevronRight class="size-4"
                                    /></Link>
                                </th>
                                <td
                                    v-if="filters.tab === 'workplaces'"
                                    class="text-center"
                                >
                                    <span
                                        class="block text-xs text-muted-foreground xl:hidden"
                                        >Employees</span
                                    >{{ row.requesters }}
                                </td>
                                <td
                                    v-for="key in metrics"
                                    :key="key"
                                    class="text-center"
                                >
                                    <span
                                        class="block text-xs text-muted-foreground xl:hidden"
                                        >{{ labels[key] }}</span
                                    >
                                    <Link
                                        :aria-label="
                                            labels[key] + ', ' + row[key]
                                        "
                                        v-if="row[key]"
                                        :href="drill(row, key)"
                                        class="inline-grid min-h-11 min-w-11 place-items-center font-semibold text-primary hover:underline"
                                        >{{ row[key] }}</Link
                                    ><span v-else class="text-muted-foreground"
                                        >0</span
                                    >
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-else
                class="rounded-xl border border-dashed px-4 py-10 text-center text-sm"
            >
                <p class="font-medium">No requests match these filters.</p>
                <Link
                    :href="resetUrl"
                    preserve-scroll
                    class="mt-2 inline-block text-primary underline"
                    >Clear filters</Link
                >
            </div>
            <PaginationLinks
                :links="results.links"
                :from="results.from"
                :to="results.to"
                :total="results.total"
            /> </template
        ><Dialog :open="!!detail" @update:open="closeDetail">
            <DialogContent
                v-if="detail"
                class="max-h-[90svh] overflow-y-auto sm:max-w-xl"
            >
                <DialogTitle>Request #{{ detail.id }}</DialogTitle>
                <DialogDescription
                    >{{ detail.workplace }} ·
                    {{ formatDateTime(detail.created_at) }}</DialogDescription
                >
                <div class="flex flex-wrap items-center gap-3 border-y py-3">
                    <RequesterAvatar
                        :name="detail.full_name"
                        :src="detail.avatar"
                        large
                    />
                    <div class="min-w-0 flex-1 wrap-anywhere">
                        <h2 class="font-semibold">{{ detail.full_name }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ detail.employee_code }}
                        </p>
                    </div>
                    <StatusBadge
                        :label="labels[detail.code_status]"
                        :tone="tones[detail.code_status]"
                    />
                </div>
                <dl
                    class="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-sm wrap-anywhere [&_dt]:text-muted-foreground"
                >
                    <template v-if="detail.reason"
                        ><dt>Request reason</dt>
                        <dd>{{ detail.reason }}</dd></template
                    >
                    <dt>Reviewed by</dt>
                    <dd>{{ detail.reviewer ?? 'Awaiting review' }}</dd>
                    <dt>Decision time</dt>
                    <dd>{{ formatDateTime(detail.reviewed_at) }}</dd>
                    <template v-if="detail.notes"
                        ><dt>Review notes</dt>
                        <dd>{{ detail.notes }}</dd></template
                    >
                    <dt>Expiry</dt>
                    <dd>{{ formatDateTime(detail.expires_at) }}</dd>
                    <dt>Used</dt>
                    <dd>{{ formatDateTime(detail.used_at) }}</dd>
                    <template v-if="detail.revoked_at"
                        ><dt>Revoked</dt>
                        <dd>
                            {{ formatDateTime(detail.revoked_at) }}
                        </dd></template
                    >
                </dl>
                <div class="space-y-2 border-t pt-3 text-sm">
                    <h3 class="font-semibold">Attendance</h3>
                    <template v-if="detail.attendance">
                        <Link
                            :href="attendance(detail.attendance.id)"
                            class="text-primary underline"
                            >{{ detail.attendance.transaction }} ·
                            {{ detail.attendance.type }}</Link
                        >
                        <p>{{ formatDateTime(detail.attendance.time) }}</p>
                        <GeofenceBadge :status="detail.attendance.geofence" />
                        <span v-if="detail.attendance.simulated"
                            >Simulated location</span
                        >
                        <AttendancePhoto
                            v-if="detail.attendance.has_photo"
                            :key="detail.attendance.id"
                            :url="photo.url(detail.attendance.id)"
                        />
                    </template>
                    <p v-else>
                        {{
                            detail.code_status === 'used'
                                ? 'Code marked used without a linked attendance record.'
                                : 'No attendance recorded.'
                        }}
                    </p>
                </div>
                <Button v-if="hr" variant="outline" as-child
                    ><Link
                        :href="
                            employeeReport(detail.employee_id, {
                                query: {
                                    month: detail.created_at.slice(0, 7),
                                    view: 'issued',
                                },
                            })
                        "
                        >View employee monitoring</Link
                    ></Button
                >
            </DialogContent>
        </Dialog>
    </div>
</template>
