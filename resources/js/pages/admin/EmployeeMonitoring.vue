<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ArrowUpDown, Search } from '@lucide/vue';
import { reactive, ref } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { getInitials } from '@/composables/useInitials';
import { metrics, periodLabel } from '@/lib/employeeMonitoring';
import type {
    Counts,
    MonitoringFilters,
    MonitoredEmployee,
} from '@/lib/employeeMonitoring';
import { index, show } from '@/routes/admin/employee-monitoring';
import type { Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employee Monitoring', href: index() }] },
});
const props = defineProps<{
    filters: MonitoringFilters;
    employees: Paginated<MonitoredEmployee & { counts: Counts }>;
    workplaces: { id: number; name: string }[];
}>();
const columns = [{ key: 'full_name', label: 'Employee' }, ...metrics] as const;
const customRange = ref(!!props.filters.date_from);

const form = reactive({
    search: props.filters.search ?? '',
    workplace_id: props.filters.workplace_id ?? '',
    month: props.filters.month,
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    sort: props.filters.sort,
    direction: props.filters.direction,
});

function toggleRange(): void {
    if (customRange.value) {
        form.month = form.date_from.slice(0, 7) || props.filters.month;
    } else {
        const month = form.month || props.filters.month;
        const [year, number] = month.split('-').map(Number);
        form.date_from = month + '-01';
        form.date_to = new Date(Date.UTC(year, number, 0))
            .toISOString()
            .slice(0, 10);
    }
    customRange.value = !customRange.value;
}

const query = () => ({
    search: form.search || undefined,
    workplace_id: form.workplace_id || undefined,
    sort: form.sort,
    direction: form.direction,
    ...(customRange.value
        ? { date_from: form.date_from, date_to: form.date_to }
        : { month: form.month }),
});
const { busy, error, retry, retryable } = useAutoFilters(index.url(), query, {
    requireDates: true,
    maxDays: 31,
    only: ['filters', 'employees'],
});

function sortLink(key: MonitoringFilters['sort']) {
    const direction =
        props.filters.sort === key
            ? props.filters.direction === 'asc'
                ? 'desc'
                : 'asc'
            : key === 'full_name'
              ? 'asc'
              : 'desc';
    return index({
        query: {
            ...(error.value ? props.filters : query()),
            sort: key,
            direction,
            page: undefined,
        },
    });
}
</script>

<template>
    <div class="min-w-0 space-y-5 p-4 md:p-6">
        <Head title="Employee Monitoring" />
        <header class="space-y-1">
            <h1 class="text-xl font-semibold tracking-tight">
                Employee Monitoring
            </h1>
            <p class="text-sm text-muted-foreground">
                Select an employee to compare months, or a total to review the
                records behind it.
            </p>
        </header>
        <div
            class="grid items-end gap-3 border-y py-4 text-sm sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_auto]"
        >
            <label class="grid min-w-0 gap-1.5 font-medium"
                >Employee
                <span class="relative"
                    ><Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        name="search"
                        type="search"
                        class="pl-9 font-normal"
                        placeholder="Name or employee code"
                        v-model="form.search"
                        maxlength="100"
                    />
                </span>
            </label>
            <label class="grid min-w-0 gap-1.5 font-medium"
                >Assigned workplace
                <select
                    class="h-9 rounded-md border bg-background px-2 font-normal"
                    name="workplace_id"
                    v-model="form.workplace_id"
                >
                    <option value="">All workplaces</option>
                    <option
                        v-for="place in workplaces"
                        :key="place.id"
                        :value="place.id"
                    >
                        {{ place.name }}
                    </option>
                </select>
            </label>
            <div class="grid min-w-0 gap-1.5">
                <div class="flex flex-wrap items-center justify-between gap-1">
                    <span class="font-medium">{{
                        customRange ? 'Up to 31 days' : 'Reporting month'
                    }}</span>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center px-2 text-sm font-medium text-primary underline underline-offset-4"
                        :aria-expanded="customRange"
                        @click="toggleRange"
                    >
                        {{ customRange ? 'By month' : 'Date range' }}
                    </button>
                </div>
                <div v-if="customRange" class="grid gap-2">
                    <Input
                        type="date"
                        name="date_from"
                        aria-label="From"
                        v-model="form.date_from"
                        required
                    />
                    <Input
                        type="date"
                        name="date_to"
                        aria-label="Through"
                        v-model="form.date_to"
                        required
                    />
                </div>
                <Input
                    v-else
                    aria-label="Reporting month"
                    type="month"
                    name="month"
                    required
                    v-model="form.month"
                    class="font-normal"
                />
            </div>
            <Button variant="ghost" as-child
                ><Link :href="index()">Reset</Link></Button
            >
            <FilterFeedback
                :busy="busy"
                :error="error"
                :retryable="retryable"
                @retry="retry"
            />
        </div>
        <template v-if="!busy && !error"
            ><section class="space-y-3" aria-label="Monthly totals">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2 class="font-semibold">{{ periodLabel(filters) }}</h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ employees.total }}
                        {{
                            employees.total === 1 ? 'employee' : 'employees'
                        }}</span
                    >
                </div>
                <div class="space-y-3 xl:hidden">
                    <div class="flex items-end gap-2">
                        <label
                            class="grid min-w-0 flex-1 gap-1 text-sm font-medium"
                            >Sort by
                            <select
                                class="h-11 min-w-0 rounded-lg border bg-card px-2"
                                v-model="form.sort"
                            >
                                <option
                                    v-for="column in columns"
                                    :key="column.key"
                                    :value="column.key"
                                >
                                    {{ column.label }}
                                </option>
                            </select></label
                        >
                        <Button
                            variant="outline"
                            class="min-h-11"
                            @click="
                                form.direction =
                                    form.direction === 'asc' ? 'desc' : 'asc'
                            "
                            ><ArrowUp
                                v-if="form.direction === 'asc'"
                            /><ArrowDown v-else />{{
                                form.direction === 'asc'
                                    ? 'Ascending'
                                    : 'Descending'
                            }}</Button
                        >
                    </div>
                    <p
                        v-if="!employees.total"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        No employees match these filters.
                    </p>
                    <article
                        v-for="person in employees.data"
                        :key="person.id"
                        class="overflow-hidden rounded-xl border bg-card"
                    >
                        <Link
                            :href="
                                show(person.id, {
                                    query: {
                                        ...filters,
                                        page: employees.current_page,
                                    },
                                })
                            "
                            class="flex min-h-14 items-center justify-between gap-3 p-3 hover:bg-muted"
                        >
                            <div class="min-w-0">
                                <EmployeeIdentity
                                    :name="person.name"
                                    :office="person.workplace"
                                /><span
                                    v-if="!person.active"
                                    class="text-xs text-muted-foreground"
                                    >Inactive</span
                                >
                            </div>
                            <span
                                class="text-sm font-medium underline underline-offset-4"
                                >View</span
                            >
                        </Link>
                        <div
                            class="grid grid-cols-2 gap-px border-t bg-border sm:grid-cols-3"
                        >
                            <Link
                                v-for="metric in metrics"
                                :key="metric.key"
                                :href="
                                    show(person.id, {
                                        query: {
                                            ...filters,
                                            page: employees.current_page,
                                            view: metric.view,
                                        },
                                    })
                                "
                                class="flex min-h-14 flex-col justify-between bg-card px-3 py-2 text-sm hover:bg-muted"
                            >
                                <span class="text-muted-foreground">{{
                                    metric.label
                                }}</span
                                ><strong class="text-base tabular-nums">{{
                                    person.counts[metric.key]
                                }}</strong></Link
                            >
                        </div>
                    </article>
                </div>
                <div
                    class="hidden overflow-x-auto rounded-lg border xl:block"
                    tabindex="0"
                    role="region"
                    aria-label="Sortable employee activity"
                >
                    <table
                        class="w-full min-w-[780px] table-fixed text-sm tabular-nums"
                    >
                        <thead class="border-b bg-muted text-xs">
                            <tr>
                                <th
                                    v-for="column in columns"
                                    :key="column.key"
                                    scope="col"
                                    :aria-sort="
                                        filters.sort === column.key
                                            ? filters.direction === 'asc'
                                                ? 'ascending'
                                                : 'descending'
                                            : 'none'
                                    "
                                    :class="
                                        column.key === 'full_name'
                                            ? 'sticky left-0 z-10 w-44 border-r bg-muted text-left lg:w-64'
                                            : 'w-24'
                                    "
                                >
                                    <Link
                                        :href="sortLink(column.key)"
                                        class="inline-flex min-h-14 w-full items-center gap-1 px-2 hover:text-primary"
                                        :class="[
                                            filters.sort === column.key
                                                ? 'text-primary'
                                                : 'text-muted-foreground',
                                            column.key === 'full_name'
                                                ? 'pl-4'
                                                : 'justify-center',
                                        ]"
                                    >
                                        {{ column.label }}
                                        <component
                                            :is="
                                                filters.sort !== column.key
                                                    ? ArrowUpDown
                                                    : filters.direction ===
                                                        'asc'
                                                      ? ArrowUp
                                                      : ArrowDown
                                            "
                                            class="size-3.5 shrink-0"
                                        />
                                    </Link>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="person in employees.data"
                                :key="person.id"
                                class="group hover:bg-muted/40"
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 w-44 border-r bg-background px-3 py-3 text-left font-normal group-hover:bg-muted lg:w-64"
                                >
                                    <Link
                                        :href="
                                            show(person.id, {
                                                query: {
                                                    ...filters,
                                                    page: employees.current_page,
                                                },
                                            })
                                        "
                                        class="flex items-center gap-3 hover:text-primary"
                                    >
                                        <span
                                            class="hidden size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary lg:grid"
                                            >{{
                                                getInitials(person.name)
                                            }}</span
                                        >
                                        <span class="min-w-0"
                                            ><EmployeeIdentity
                                                :name="person.name"
                                                :office="person.workplace"
                                            /><span
                                                v-if="!person.active"
                                                class="text-xs text-muted-foreground"
                                                >Inactive</span
                                            ></span
                                        ></Link
                                    >
                                </th>
                                <td
                                    v-for="metric in metrics"
                                    :key="metric.key"
                                    class="text-center"
                                >
                                    <Link
                                        :href="
                                            show(person.id, {
                                                query: {
                                                    ...filters,
                                                    page: employees.current_page,
                                                    view: metric.view,
                                                },
                                            })
                                        "
                                        class="inline-grid min-h-11 min-w-11 place-items-center rounded-md text-base hover:bg-primary/10 hover:underline"
                                        :class="
                                            person.counts[metric.key]
                                                ? 'font-semibold text-primary'
                                                : 'text-muted-foreground'
                                        "
                                        :aria-label="
                                            person.name +
                                            ', ' +
                                            metric.label +
                                            ', ' +
                                            person.counts[metric.key]
                                        "
                                        >{{ person.counts[metric.key] }}</Link
                                    >
                                </td>
                            </tr>
                            <tr v-if="!employees.total">
                                <td
                                    :colspan="columns.length"
                                    class="py-10 text-center text-muted-foreground"
                                >
                                    No employees match these filters.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs leading-relaxed text-muted-foreground">
                    Codes are grouped by issue date. Entries outside the
                    workplace and completed corrections use the DTR workday. Two
                    entries outside the workplace on the same day count as one
                    affected day. Simulated locations are excluded.
                </p>
            </section>
            <PaginationLinks
                :links="employees.links"
                :from="employees.from"
                :to="employees.to"
                :total="employees.total"
            />
        </template>
    </div>
</template>
