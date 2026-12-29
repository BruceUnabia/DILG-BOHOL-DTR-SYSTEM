<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, ChevronDown, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DailyTimeRecordActions from '@/components/dtr/DailyTimeRecordActions.vue';
import DailyTimeRecordTable from '@/components/dtr/DailyTimeRecordTable.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { getInitials } from '@/composables/useInitials';
import { todayDate } from '@/lib/dtr';
import { download, index } from '@/routes/admin/daily-time-record';
import type { DailyTimeRecordDay, Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Daily Time Record', href: index() }] },
});

const props = defineProps<{
    employees: {
        id: number;
        full_name: string;
        employee_code: string;
        default_workplace_id: number | null;
    }[];
    workplaces: { id: number; name: string }[];
    canReviewAll: boolean;
    canDownloadWorkbook: boolean;
    filters: {
        employee_id: number | null;
        workplace_id: number | null;
        date_from: string;
        date_to: string;
    };
    reports: Paginated<{
        id: number;
        name: string;
        code: string;
        canDownload: boolean;
        rows: DailyTimeRecordDay[];
    }> | null;
    period: string;
    certification: string;
}>();

const workplaceId = ref(props.filters.workplace_id ?? '');
const employeeId = ref(props.filters.employee_id ?? '');
const start = ref(props.filters.date_from);
const end = ref(props.filters.date_to);
const availableEmployees = computed(() =>
    props.employees.filter(
        (employee) =>
            !workplaceId.value ||
            employee.default_workplace_id === workplaceId.value,
    ),
);
watch(workplaceId, () => {
    if (
        !availableEmployees.value.some(
            (employee) => employee.id === employeeId.value,
        )
    ) {
        employeeId.value = '';
    }
});
const { busy, error, retry, retryable } = useAutoFilters(
    index.url(),
    () => {
        if (!props.canReviewAll && !employeeId.value) return null;
        return {
            workplace_id: props.canReviewAll ? workplaceId.value : undefined,
            employee_id: employeeId.value,
            date_from: start.value,
            date_to: end.value,
        };
    },
    { requireDates: true, maxDays: 31 },
);
const changed = computed(
    () =>
        (employeeId.value || null) !== props.filters.employee_id ||
        (workplaceId.value || null) !== props.filters.workplace_id ||
        start.value !== props.filters.date_from ||
        end.value !== props.filters.date_to,
);
function recordUrl(employeeId: number, format: 'xlsx' | 'csv' | 'print') {
    return download.url({
        query: { ...props.filters, employee_id: employeeId, format },
    });
}

const results = computed(() =>
    props.reports?.data.map((report) => {
        const employee = props.employees.find((item) => item.id === report.id);
        return {
            ...report,
            workplace: props.workplaces.find(
                (item) => item.id === employee?.default_workplace_id,
            )?.name,
            attendance: report.rows.filter((row) => row.punches.some(Boolean))
                .length,
            business: report.rows.filter(
                (row) =>
                    row.morning ||
                    row.afternoon ||
                    (row.fullDay &&
                        !['SATURDAY', 'SUNDAY'].includes(row.fullDay)),
            ).length,
        };
    }),
);

function selectMonth(offset: number): void {
    const today = new Date(todayDate() + 'T00:00:00Z');
    const month = today.getUTCMonth() + offset;
    const date = (month: number, day: number) =>
        new Date(Date.UTC(today.getUTCFullYear(), month, day))
            .toISOString()
            .slice(0, 10);
    start.value = date(month, 1);
    end.value = date(month + 1, 0);
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-5 p-4 md:p-6">
        <Head title="Daily Time Record" />
        <header class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight">
                Daily Time Record
            </h1>
            <p class="text-sm text-muted-foreground">
                Review attendance and approved Official Business for up to 31
                days.
            </p>
        </header>
        <div class="space-y-4 rounded-xl border bg-card p-4 sm:p-5">
            <div
                class="grid gap-3 text-sm font-medium sm:grid-cols-2"
                :class="{
                    'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.5fr)_10.5rem_10.5rem]':
                        canReviewAll,
                    'xl:grid-cols-[minmax(0,1fr)_12rem_12rem]': !canReviewAll,
                }"
            >
                <label v-if="canReviewAll" class="grid min-w-0 gap-1.5"
                    >Workplace
                    <select
                        name="workplace_id"
                        v-model="workplaceId"
                        class="h-10 w-full min-w-0 rounded-md border border-input px-2 font-normal"
                    >
                        <option value="">All workplaces</option>
                        <option
                            v-for="workplace in workplaces"
                            :key="workplace.id"
                            :value="workplace.id"
                        >
                            {{ workplace.name }}
                        </option>
                    </select>
                </label>
                <label class="grid min-w-0 gap-1.5"
                    >Employee
                    <select
                        name="employee_id"
                        v-model="employeeId"
                        :required="!canReviewAll"
                        class="h-10 w-full min-w-0 rounded-md border border-input px-2 font-normal"
                    >
                        <option value="" :disabled="!canReviewAll">
                            {{
                                canReviewAll
                                    ? 'All employees'
                                    : 'Select an employee'
                            }}
                        </option>
                        <option
                            v-for="employee in availableEmployees"
                            :key="employee.id"
                            :value="employee.id"
                        >
                            {{ employee.full_name }} ({{
                                employee.employee_code
                            }})
                        </option>
                    </select>
                </label>
                <label class="grid min-w-0 gap-1.5"
                    >Start date
                    <Input
                        name="date_from"
                        type="date"
                        v-model="start"
                        required
                        class="h-10 font-normal"
                    />
                </label>
                <label class="grid min-w-0 gap-1.5"
                    >End date
                    <Input
                        name="date_to"
                        type="date"
                        v-model="end"
                        :min="start"
                        required
                        class="h-10 font-normal"
                    />
                </label>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="selectMonth(0)"
                        >This month</Button
                    >
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="selectMonth(-1)"
                        >Last month</Button
                    >
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button variant="ghost" as-child
                        ><Link :href="index()">Reset</Link></Button
                    >
                </div>
            </div>
            <FilterFeedback
                :busy="busy"
                :error="error"
                :retryable="retryable"
                @retry="retry"
            />
        </div>

        <template v-if="!busy && !error"
            ><section
                v-if="reports"
                class="min-w-0 space-y-4"
                aria-labelledby="dtr-period"
            >
                <div>
                    <h2
                        id="dtr-period"
                        class="flex items-center gap-2 text-lg font-semibold tracking-tight"
                    >
                        <CalendarDays class="size-5 text-primary" />{{ period }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ reports.total }}
                        {{ reports.total === 1 ? 'employee' : 'employees' }} ·
                        {{
                            workplaces.find(
                                (item) => item.id === filters.workplace_id,
                            )?.name ??
                            (canReviewAll
                                ? 'All workplaces'
                                : 'Assigned workplace')
                        }}
                    </p>
                </div>
                <div
                    v-if="!reports.total"
                    class="rounded-xl border bg-card px-4 py-12 text-center"
                >
                    <Users class="mx-auto mb-3 size-7 text-muted-foreground" />
                    <p class="font-semibold">
                        No employees match these filters
                    </p>
                    <Link
                        :href="index()"
                        class="mt-2 inline-block text-sm text-primary underline"
                        >Clear filters</Link
                    >
                </div>
                <div
                    v-else
                    class="divide-y overflow-hidden rounded-xl border bg-card"
                >
                    <div
                        class="hidden grid-cols-[minmax(0,1fr)_9rem_10rem_1.25rem] gap-4 bg-muted/60 px-5 py-3 text-xs font-semibold text-muted-foreground lg:grid"
                    >
                        <span>Employee</span
                        ><span>Days with attendance entries</span
                        ><span>Official Business</span>
                    </div>
                    <details
                        v-for="report in results"
                        :key="report.id"
                        :open="!!filters.employee_id"
                        class="group"
                    >
                        <summary
                            class="grid cursor-pointer list-none grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-4 text-sm group-open:bg-secondary/60 hover:bg-muted/60 focus-visible:-outline-offset-2 lg:grid-cols-[minmax(0,1fr)_9rem_10rem_1.25rem] lg:gap-4 lg:px-5 [&::-webkit-details-marker]:hidden"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    class="grid size-10 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                    aria-hidden="true"
                                    >{{ getInitials(report.name) }}</span
                                >
                                <span class="min-w-0 wrap-anywhere">
                                    <strong class="font-semibold">{{
                                        report.name
                                    }}</strong>
                                    <span
                                        class="mt-0.5 block text-xs text-muted-foreground"
                                        >{{ report.code
                                        }}<template v-if="report.workplace">
                                            · {{ report.workplace }}</template
                                        ></span
                                    >
                                </span>
                            </span>
                            <span
                                class="flex flex-wrap gap-x-4 gap-y-1 text-xs tabular-nums lg:contents lg:text-sm"
                            >
                                <span
                                    :class="
                                        report.attendance
                                            ? 'font-semibold'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ report.attendance }}
                                    {{ report.attendance === 1 ? 'day' : 'days'
                                    }}<span class="lg:sr-only">
                                        with attendance entries</span
                                    ></span
                                >
                                <span
                                    :class="
                                        report.business
                                            ? 'font-semibold text-primary'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ report.business }}
                                    {{ report.business === 1 ? 'day' : 'days'
                                    }}<span class="lg:sr-only">
                                        on Official Business</span
                                    ></span
                                >
                            </span>
                            <ChevronDown
                                class="col-start-2 row-start-1 size-5 text-muted-foreground group-open:rotate-180 motion-safe:transition-transform lg:col-auto lg:row-auto"
                            />
                        </summary>
                        <div
                            class="dilg-tab-panel-enter min-w-0 space-y-4 p-3 sm:p-5"
                        >
                            <div
                                v-if="
                                    report.canDownload &&
                                    !changed &&
                                    !busy &&
                                    !error
                                "
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <span class="text-sm font-medium">{{
                                    period
                                }}</span>
                                <DailyTimeRecordActions
                                    :name="report.name"
                                    :download-url="
                                        recordUrl(
                                            report.id,
                                            canDownloadWorkbook
                                                ? 'xlsx'
                                                : 'csv',
                                        )
                                    "
                                    :print-url="recordUrl(report.id, 'print')"
                                />
                            </div>
                            <DailyTimeRecordTable
                                :employee-name="report.name"
                                :rows="report.rows"
                                :show-full-date="
                                    filters.date_from.slice(0, 7) !==
                                    filters.date_to.slice(0, 7)
                                "
                            />
                            <footer
                                class="grid gap-3 text-xs leading-relaxed wrap-anywhere text-muted-foreground sm:grid-cols-2 sm:gap-8"
                            >
                                <div>
                                    {{ certification }}
                                    <p
                                        class="mt-2 font-semibold text-foreground"
                                    >
                                        {{ report.name }}
                                    </p>
                                </div>
                                <div>
                                    Verified as to the prescribed office hours
                                    <p
                                        class="mt-2 font-semibold text-foreground"
                                    >
                                        In Charge
                                    </p>
                                </div>
                            </footer>
                        </div>
                    </details>
                </div>
                <PaginationLinks
                    v-if="reports.last_page > 1"
                    :links="reports.links"
                    :from="reports.from"
                    :to="reports.to"
                    :total="reports.total"
                />
            </section>
            <p
                v-else
                class="rounded-xl border border-dashed bg-card p-8 text-center text-sm text-muted-foreground"
            >
                Choose an employee to review their time record.
            </p>
        </template>
    </div>
</template>
