<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronRight,
    Search,
    SlidersHorizontal,
    X,
    RotateCcw,
    LoaderCircle,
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
import { useAutoFilters } from '@/composables/useAutoFilters';
import { formatDateTime, formatShortDate } from '@/lib/dtr';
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
    history: 'Request history',
    employees: 'By employee',
    workplaces: 'By workplace',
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
    no_punch: 'Redeemed without a punch',
    unused: 'Unused issued code',
};
type Tab = keyof typeof tabs;
type Counts = Record<keyof typeof labels | 'requesters', number>;
type Ticket = {
    id: number;
    employee_id: number;
    full_name: string;
    employee_code: string;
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
const period = ref(
    props.periods.find(
        (p) => p.from === form.date_from && p.to === form.date_to,
    )?.label ?? 'Custom',
);
const { busy, error } = useAutoFilters(index.url(), () => ({ ...form }), {
    requireDates: true,
    only: ['filters', 'results', 'summary', 'statusTotals', 'detail'],
});
const totals = computed(() => props.statusTotals ?? props.summary);
const extraFilters = computed(
    () =>
        [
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
const resetUrl = computed(() => index({ query: { tab: form.tab } }));
const historyColumns = {
    full_name: 'Employee',
    workplace: 'Workplace',
    created_at: 'Requested',
    reviewer: 'Reviewed by',
    code_status: 'Status',
};
const columns = computed<Record<string, string>>(() => {
    if (props.filters.tab === 'history') return historyColumns;
    if (props.filters.tab === 'employees')
        return { full_name: 'Employee', ...labels };
    return { workplace: 'Workplace', requesters: 'Employees', ...labels };
});
const metrics = computed(() => Object.keys(labels) as (keyof typeof labels)[]);
const control =
    'h-9 min-w-0 w-full rounded-md border bg-background px-2 font-normal';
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
        <header class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight">
                Access Code Monitoring
            </h1>
            <p class="text-sm text-muted-foreground">
                Filter temporary codes by request date and original workplace.
            </p>
        </header>
        <section
            aria-label="Request filters"
            class="grid grid-cols-1 gap-3 rounded-xl border bg-card p-4 text-sm font-medium [&_label]:grid [&_label]:min-w-0 [&_label]:gap-1.5"
        >
            <div
                class="grid grid-cols-2 items-end gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(9rem,0.75fr)_auto]"
            >
                <label class="col-span-full sm:col-auto"
                    >Search requests
                    <span class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="form.search"
                            name="search"
                            type="search"
                            maxlength="100"
                            placeholder="Name, employee ID or #request"
                            class="pl-9 font-normal"
                        />
                    </span>
                </label>
                <label
                    >Workplace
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
                <div
                    class="col-span-full flex flex-wrap items-center justify-between gap-1 sm:col-auto"
                >
                    <Button
                        type="button"
                        variant="outline"
                        aria-controls="extra-filters"
                        :aria-expanded="expanded"
                        @click="expanded = !expanded"
                    >
                        <SlidersHorizontal />{{
                            expanded ? 'Fewer filters' : 'More filters'
                        }}
                        <span
                            v-if="selectedExtras.length"
                            class="rounded-full bg-primary px-1.5 text-xs text-primary-foreground"
                            >{{ selectedExtras.length }}</span
                        >
                    </Button>
                    <Button variant="ghost" as-child
                        ><Link :href="resetUrl" preserve-scroll replace
                            ><RotateCcw />Reset</Link
                        ></Button
                    >
                </div>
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
                class="grid gap-3 border-t pt-3 sm:grid-cols-3"
            >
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
                    v-if="filters.tab === 'history'"
                    class="flex items-end gap-2 sm:col-span-full lg:hidden"
                >
                    <label class="flex-1"
                        >Sort by
                        <select
                            name="sort"
                            v-model="form.sort"
                            :class="control"
                        >
                            <option
                                v-for="(title, key) in historyColumns"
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
            <p v-if="error" role="alert" class="text-destructive">
                {{ error }}
            </p>
        </section>
        <section aria-label="Filter by status" class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold">Filter by status</h2>
                <span class="text-xs text-muted-foreground">
                    {{ formatShortDate(filters.date_from) }} –
                    {{ formatShortDate(filters.date_to) }}
                </span>
            </div>
            <div class="grid grid-cols-4 gap-1.5 lg:grid-cols-8">
                <button
                    v-for="key in metrics"
                    :key="key"
                    type="button"
                    :aria-pressed="(form.status ?? 'total') === key"
                    :title="
                        key === 'issued'
                            ? 'Active, used, expired and revoked codes'
                            : undefined
                    "
                    @click="
                        form.status =
                            key === 'total' || key === form.status
                                ? undefined
                                : key
                    "
                    class="flex flex-col items-center gap-1 rounded-lg border bg-card px-1 py-2.5 text-sm transition-colors hover:border-primary/50 hover:bg-muted aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                >
                    <span class="text-xs font-medium">{{
                        key === 'total' ? 'All' : labels[key]
                    }}</span>
                    <strong class="text-xl leading-tight tabular-nums">{{
                        totals[key]
                    }}</strong>
                </button>
            </div>
            <p class="text-xs text-muted-foreground">
                Issued includes active, used, expired and revoked codes.
            </p>
        </section>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b">
            <nav
                class="flex gap-x-3 text-xs font-medium min-[380px]:gap-x-4 min-[380px]:text-sm"
                aria-label="Monitoring views"
            >
                <Link
                    v-for="(label, key) in tabs"
                    :key="key"
                    :href="viewTab(key)"
                    preserve-scroll
                    :aria-current="filters.tab === key ? 'page' : undefined"
                    class="border-b-2 border-transparent py-3 text-muted-foreground hover:text-foreground aria-[current=page]:border-primary aria-[current=page]:text-primary"
                >
                    {{ label }}
                </Link>
            </nav>
            <p
                role="status"
                class="flex items-center gap-2 pb-2 text-sm text-muted-foreground sm:py-2"
            >
                <template v-if="busy"
                    ><LoaderCircle class="size-4 animate-spin" />Updating
                    results…</template
                >
                <template v-else
                    >{{ summary.total }}
                    {{ summary.total === 1 ? 'request' : 'requests' }} ·
                    {{ summary.requesters }}
                    {{
                        summary.requesters === 1 ? 'employee' : 'employees'
                    }}</template
                >
            </p>
        </div>
        <div
            v-if="results.total"
            :class="
                filters.tab === 'history'
                    ? 'lg:overflow-x-auto lg:rounded-xl lg:border'
                    : 'overflow-x-auto rounded-xl border'
            "
            :aria-busy="busy"
            role="region"
            tabindex="0"
            aria-label="Access code records"
        >
            <table
                class="w-full text-left text-sm tabular-nums"
                :class="
                    filters.tab === 'history'
                        ? 'block lg:table lg:min-w-[860px]'
                        : 'min-w-[860px]'
                "
            >
                <thead
                    class="border-b bg-muted text-xs text-muted-foreground"
                    :class="{
                        'hidden lg:table-header-group':
                            filters.tab === 'history',
                    }"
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
                                    ? 'sticky left-0 z-10 border-r bg-muted'
                                    : ''
                            "
                        >
                            <Link
                                :href="sort(String(key))"
                                preserve-scroll
                                class="flex min-h-12 items-center gap-1 px-3 hover:text-primary"
                            >
                                {{ title
                                }}<component
                                    :is="
                                        filters.sort !== key
                                            ? ArrowUpDown
                                            : filters.direction === 'asc'
                                              ? ArrowUp
                                              : ArrowDown
                                    "
                                    class="size-3.5 shrink-0"
                                />
                            </Link>
                        </th>
                        <th v-if="filters.tab === 'history'" class="px-3">
                            Attendance
                        </th>
                    </tr>
                </thead>
                <tbody
                    :class="
                        filters.tab === 'history'
                            ? 'grid gap-3 lg:table-row-group lg:divide-y'
                            : 'divide-y'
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
                                ? 'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 rounded-xl border bg-card p-3 lg:table-row lg:border-0 lg:bg-transparent'
                                : '[&>td]:p-3'
                        "
                    >
                        <template v-if="'id' in row">
                            <th
                                scope="row"
                                class="min-w-0 font-normal lg:sticky lg:left-0 lg:border-r lg:bg-background lg:px-3 lg:py-3 lg:group-hover:bg-muted"
                            >
                                <div class="flex items-center gap-2 lg:w-52">
                                    <RequesterAvatar
                                        :src="row.avatar"
                                        :name="row.full_name"
                                    />
                                    <Link
                                        :href="
                                            show(row.id, {
                                                query: {
                                                    ...filters,
                                                    page: results.current_page,
                                                },
                                            })
                                        "
                                        preserve-scroll
                                        class="min-w-0 text-primary hover:underline"
                                    >
                                        <strong class="block wrap-anywhere">{{
                                            row.full_name
                                        }}</strong
                                        ><span
                                            class="text-xs text-muted-foreground"
                                            >{{ row.employee_code }} · #{{
                                                row.id
                                            }}</span
                                        >
                                    </Link>
                                </div>
                            </th>
                            <td class="col-span-full pt-1 lg:pt-0">
                                {{ row.workplace }}
                            </td>
                            <td
                                class="col-span-full text-muted-foreground lg:text-foreground"
                            >
                                {{ formatDateTime(row.created_at) }}
                            </td>
                            <td
                                class="col-span-full text-muted-foreground lg:text-foreground"
                            >
                                <span class="lg:hidden">{{
                                    row.reviewer
                                        ? 'Reviewed by ' + row.reviewer
                                        : 'No reviewer yet'
                                }}</span>
                                <span class="hidden lg:inline">{{
                                    row.reviewer ?? '—'
                                }}</span>
                            </td>
                            <td class="col-start-2 row-start-1">
                                <StatusBadge
                                    :tone="tones[row.code_status]"
                                    :label="labels[row.code_status]"
                                />
                            </td>
                            <td class="col-span-full">
                                <Link
                                    v-if="row.punch_id"
                                    :href="attendance(row.punch_id)"
                                    class="text-primary underline"
                                    >View punch</Link
                                ><span
                                    v-else
                                    :class="
                                        row.code_status === 'used'
                                            ? 'text-amber-800 dark:text-amber-300'
                                            : 'hidden text-muted-foreground lg:inline'
                                    "
                                    >{{
                                        row.code_status === 'used'
                                            ? 'Redeemed without punch'
                                            : '—'
                                    }}</span
                                >
                            </td>
                        </template>
                        <template v-else>
                            <th
                                scope="row"
                                class="sticky left-0 border-r bg-background px-3 py-3 group-hover:bg-muted"
                            >
                                <Link
                                    :href="drill(row)"
                                    class="flex min-w-32 items-center justify-between gap-1 text-primary hover:underline"
                                    ><span
                                        >{{ row.full_name ?? row.workplace
                                        }}<small
                                            class="block font-normal text-muted-foreground"
                                            >{{ row.employee_code }}</small
                                        ></span
                                    ><ChevronRight class="size-4"
                                /></Link>
                            </th>
                            <td
                                v-if="filters.tab === 'workplaces'"
                                class="text-center"
                            >
                                {{ row.requesters }}
                            </td>
                            <td
                                v-for="key in metrics"
                                :key="key"
                                class="text-center"
                            >
                                <Link
                                    v-if="row[key]"
                                    :href="drill(row, key)"
                                    class="inline-grid min-h-10 min-w-10 place-items-center font-semibold text-primary hover:underline"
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
                >Reset filters</Link
            >
        </div>
        <PaginationLinks
            :links="results.links"
            :from="results.from"
            :to="results.to"
            :total="results.total"
        />
        <Dialog :open="!!detail" @update:open="closeDetail">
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
                    <dt>Redeemed</dt>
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
                                ? 'Redeemed without a valid attendance punch.'
                                : 'No linked attendance punch.'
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
