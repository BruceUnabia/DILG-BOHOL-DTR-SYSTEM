<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronRight,
    Search,
    SlidersHorizontal,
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
import { formatDateTime } from '@/lib/dtr';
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
    outcome?: string;
    date_from: string;
    date_to: string;
};
const props = defineProps<{
    filters: Filters;
    summary: Counts;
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
const form = reactive({ ...props.filters });
const expanded = ref(
    !!(form.employee_id || form.reviewer_id || form.status || form.outcome),
);
const period = ref(
    props.periods.find(
        (p) => p.from === form.date_from && p.to === form.date_to,
    )?.label ?? 'Custom',
);
const personLabel = (person: (typeof props.employees)[number]) =>
    person.full_name + ' (' + person.employee_code + ')';
const person = props.employees.find(
    (item) => item.id === Number(form.employee_id),
);
const employeeText = ref(person ? personLabel(person) : '');
const employeeError = ref('');
const errors = ref<Record<string, string>>({});
const busy = ref(false);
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
function apply(): void {
    const match = props.employees.find(
        (item) => personLabel(item) === employeeText.value,
    );
    if (employeeText.value && !match) {
        employeeError.value =
            'Select an employee from the suggestions or use the general search.';
        return;
    }
    busy.value = true;
    router.visit(
        index({ query: { ...form, employee_id: match?.id, page: undefined } }),
        {
            preserveState: 'errors',
            onError: (messages) => {
                errors.value = messages;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
function filtered(changes: Partial<Filters>) {
    return index({ query: { ...props.filters, page: undefined, ...changes } });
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
            <h1 class="text-xl font-semibold tracking-tight">
                Access Code Monitoring
            </h1>
            <p class="text-sm text-muted-foreground">
                Track temporary codes by request date. Workplace refers to the
                office on the original request.
            </p>
        </header>
        <form
            class="grid items-end gap-3 border-y py-4 text-sm font-medium sm:grid-cols-2 xl:grid-cols-[1.4fr_1fr_1fr_auto] [&_label]:grid [&_label]:min-w-0 [&_label]:gap-1.5"
            @submit.prevent="apply"
        >
            <label
                >Search requests
                <span class="relative"
                    ><Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="form.search"
                        type="search"
                        maxlength="100"
                        placeholder="Name, employee ID or #request"
                        class="pl-9 font-normal"
                /></span>
            </label>
            <label
                >Workplace<select v-model="form.workplace_id" :class="control">
                    <option :value="undefined">All workplaces</option>
                    <option
                        v-for="place in workplaces"
                        :key="place.id"
                        :value="place.id"
                    >
                        {{ place.name }}
                    </option>
                </select></label
            >
            <label
                >Request date<select
                    v-model="period"
                    :class="control"
                    @change="setPeriod"
                >
                    <option v-for="p in periods" :key="p.label">
                        {{ p.label }}
                    </option>
                    <option>Custom</option>
                </select></label
            >
            <div class="flex flex-wrap items-center gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    :aria-expanded="expanded"
                    @click="expanded = !expanded"
                    ><SlidersHorizontal /> Filters</Button
                >
                <Button type="submit" :disabled="busy">Apply</Button
                ><Button variant="ghost" as-child
                    ><Link :href="index()">Reset</Link></Button
                >
            </div>
            <div
                v-if="period === 'Custom'"
                class="col-span-full grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
            >
                <label
                    >From<Input type="date" v-model="form.date_from" required
                /></label>
                <label
                    >Through<Input
                        type="date"
                        v-model="form.date_to"
                        :min="form.date_from"
                        required
                /></label>
            </div>
            <div
                v-show="expanded"
                class="col-span-full grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
            >
                <label
                    >Employee<Input
                        type="search"
                        list="requesters"
                        v-model="employeeText"
                        class="font-normal"
                        placeholder="All employees"
                        @input="employeeError = ''"
                    />
                    <datalist id="requesters">
                        <option
                            v-for="item in employees"
                            :key="item.id"
                            :value="personLabel(item)"
                        />
                    </datalist>
                </label>
                <label
                    >Reviewed by<select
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
                    </select></label
                >
                <label
                    >Status<select v-model="form.status" :class="control">
                        <option :value="undefined">All statuses</option>
                        <option
                            v-for="key in metrics.slice(1)"
                            :key="key"
                            :value="key"
                        >
                            {{ labels[key] }}
                        </option>
                    </select></label
                >
                <label
                    >Attendance result<select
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
                    </select></label
                >
            </div>
            <p
                v-if="employeeError"
                role="alert"
                class="col-span-full text-destructive"
            >
                {{ employeeError }}
            </p>
            <p
                v-for="error in errors"
                :key="error"
                role="alert"
                class="col-span-full text-destructive"
            >
                {{ error }}
            </p>
        </form>
        <section aria-label="Request totals" class="space-y-2">
            <div
                class="flex items-center justify-between gap-2 text-xs text-muted-foreground"
            >
                <span>{{ filters.date_from }} – {{ filters.date_to }}</span
                ><span>{{ summary.requesters }} employees</span>
            </div>
            <div
                class="grid grid-cols-4 divide-x overflow-hidden rounded-lg border bg-card lg:grid-cols-8"
            >
                <Link
                    v-for="key in metrics"
                    :key="key"
                    :href="
                        filtered({
                            status:
                                key === 'total' || key === filters.status
                                    ? undefined
                                    : key,
                        })
                    "
                    class="px-1 py-3 text-center hover:bg-muted"
                    :class="
                        (filters.status ?? 'total') === key
                            ? 'bg-primary/10 text-primary'
                            : ''
                    "
                >
                    <span class="block text-xs font-medium">{{
                        labels[key]
                    }}</span>
                    <strong class="mt-1 block text-xl tabular-nums">{{
                        summary[key]
                    }}</strong>
                </Link>
            </div>
            <p class="text-xs text-muted-foreground">
                Issued includes active, used, expired and revoked codes. Select
                Requests to clear the status filter.
            </p>
        </section>
        <nav
            class="flex flex-wrap gap-x-5 border-b text-sm font-medium"
            aria-label="Monitoring views"
        >
            <Link
                v-for="(label, key) in tabs"
                :key="key"
                :href="viewTab(key)"
                :aria-current="filters.tab === key ? 'page' : undefined"
                class="border-b-2 py-3"
                :class="
                    filters.tab === key
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                >{{ label }}</Link
            >
        </nav>
        <div
            v-if="results.total"
            class="overflow-x-auto rounded-lg border"
            role="region"
            tabindex="0"
            aria-label="Access code records"
        >
            <table class="w-full min-w-[860px] text-left text-sm tabular-nums">
                <thead class="border-b bg-muted text-xs text-muted-foreground">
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
                <tbody class="divide-y">
                    <tr
                        v-for="row in results.data"
                        :key="
                            'id' in row
                                ? row.id
                                : (row.employee_id ?? row.workplace_id)
                        "
                        class="group hover:bg-muted/40 [&>td]:p-3"
                    >
                        <template v-if="'id' in row">
                            <th
                                scope="row"
                                class="sticky left-0 border-r bg-background px-3 py-3 font-normal group-hover:bg-muted"
                            >
                                <div
                                    class="flex w-40 items-center gap-2 lg:w-52"
                                >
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
                            <td>{{ row.workplace }}</td>
                            <td>{{ formatDateTime(row.created_at) }}</td>
                            <td>{{ row.reviewer ?? '—' }}</td>
                            <td>
                                <StatusBadge
                                    :tone="tones[row.code_status]"
                                    :label="labels[row.code_status]"
                                />
                            </td>
                            <td>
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
                                            : 'text-muted-foreground'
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
        <p v-else class="py-10 text-center text-sm text-muted-foreground">
            No requests match these filters.
        </p>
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
