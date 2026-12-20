<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ArrowUpDown, Search } from '@lucide/vue';
import { ref } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
        query: { ...props.filters, sort: key, direction, page: undefined },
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
        <Form
            :action="index()"
            class="grid items-end gap-3 border-y py-4 text-sm sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_auto]"
            v-slot="{ processing, errors }"
        >
            <input type="hidden" name="sort" :value="filters.sort" />
            <input type="hidden" name="direction" :value="filters.direction" />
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
                        :default-value="filters.search ?? ''"
                        maxlength="100"
                    />
                </span>
            </label>
            <label class="grid min-w-0 gap-1.5 font-medium"
                >Assigned workplace
                <select
                    class="h-9 rounded-md border bg-background px-2 font-normal"
                    name="workplace_id"
                    :value="filters.workplace_id ?? ''"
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
                        class="text-xs text-primary underline"
                        @click="customRange = !customRange"
                    >
                        {{ customRange ? 'By month' : 'Date range' }}
                    </button>
                </div>
                <div v-if="customRange" class="grid gap-2">
                    <Input
                        type="date"
                        name="date_from"
                        aria-label="From"
                        :default-value="
                            filters.date_from ?? filters.month + '-01'
                        "
                        required
                    />
                    <Input
                        type="date"
                        name="date_to"
                        aria-label="Through"
                        :default-value="filters.date_to"
                        required
                    />
                </div>
                <Input
                    v-else
                    aria-label="Reporting month"
                    type="month"
                    name="month"
                    required
                    :default-value="filters.month"
                    class="font-normal"
                />
            </div>
            <div class="flex items-center gap-2">
                <Button type="submit" :disabled="processing"
                    >Apply filters</Button
                ><Button variant="ghost" as-child
                    ><Link :href="index()">Reset</Link></Button
                >
            </div>
            <p
                v-for="error in errors"
                :key="error"
                class="col-span-full text-destructive"
                role="alert"
            >
                {{ error }}
            </p>
        </Form>
        <section class="space-y-3" aria-label="Monthly totals">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-semibold">{{ periodLabel(filters) }}</h2>
                <span class="text-sm text-muted-foreground"
                    >{{ employees.total }}
                    {{ employees.total === 1 ? 'employee' : 'employees' }}</span
                >
            </div>
            <div
                class="overflow-x-auto rounded-lg border"
                tabindex="0"
                role="region"
                aria-label="Sortable employee activity"
            >
                <table class="w-full min-w-[780px] text-sm tabular-nums">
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
                                                : filters.direction === 'asc'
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
                                        >{{ getInitials(person.name) }}</span
                                    >
                                    <span class="min-w-0 wrap-anywhere"
                                        ><strong class="block font-semibold">{{
                                            person.name
                                        }}</strong>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ person.code }} ·
                                            {{ person.workplace ?? 'Unassigned'
                                            }}{{
                                                person.active
                                                    ? ''
                                                    : ' · Inactive'
                                            }}</span
                                        >
                                    </span>
                                </Link>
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
                Codes are grouped by issue date. Outside punches and completed
                corrections use the DTR workday. Two outside punches on the same
                day count as one affected day. Simulated locations are excluded.
            </p>
        </section>
        <PaginationLinks
            :links="employees.links"
            :from="employees.from"
            :to="employees.to"
            :total="employees.total"
        />
    </div>
</template>
