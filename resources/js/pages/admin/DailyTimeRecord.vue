<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import DailyTimeRecordTable from '@/components/dtr/DailyTimeRecordTable.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import type { DailyTimeRecordDay, Paginated } from '@/types/dtr';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { download, index } from '@/routes/admin/daily-time-record';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Daily Time Record', href: index() }] },
});

defineProps<{
    employees: { id: number; full_name: string; employee_code: string }[];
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
        rows: DailyTimeRecordDay[];
    }> | null;
    period: string;
    certification: string;
}>();
</script>

<template>
    <div class="space-y-6 p-4 md:p-6">
        <Head title="Daily Time Record" />
        <h1 class="text-2xl font-semibold">Daily Time Record</h1>
        <Form
            :action="index()"
            class="flex flex-wrap items-end gap-3"
            #default="{ errors, processing }"
        >
            <label class="grid gap-1 text-sm">
                Employee
                <select
                    name="employee_id"
                    class="h-9 rounded-md border bg-background px-2"
                    :value="filters.employee_id ?? ''"
                    :required="!canReviewAll"
                >
                    <option value="" :disabled="!canReviewAll">
                        {{
                            canReviewAll
                                ? 'All employees'
                                : 'Select an employee'
                        }}
                    </option>
                    <option
                        v-for="employee in employees"
                        :key="employee.id"
                        :value="employee.id"
                    >
                        {{ employee.full_name }} ({{ employee.employee_code }})
                    </option>
                </select>
            </label>
            <label v-if="canReviewAll" class="grid gap-1 text-sm">
                Workplace
                <select
                    name="workplace_id"
                    class="h-9 rounded-md border bg-background px-2"
                    :value="filters.workplace_id ?? ''"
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
            <label class="grid gap-1 text-sm">
                Start date
                <Input
                    name="date_from"
                    type="date"
                    :default-value="filters.date_from"
                    required
                />
            </label>
            <label class="grid gap-1 text-sm">
                End date
                <Input
                    name="date_to"
                    type="date"
                    :default-value="filters.date_to"
                    required
                />
            </label>
            <Button type="submit" :disabled="processing">Review DTR</Button>
            <p
                v-if="Object.keys(errors).length"
                class="w-full text-sm text-destructive"
            >
                {{
                    errors.employee_id ||
                    errors.workplace_id ||
                    errors.date_from ||
                    errors.date_to
                }}
            </p>
        </Form>

        <section v-if="reports" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="font-medium">
                    {{ period }} ? {{ reports.total }}
                    {{ reports.total === 1 ? 'employee' : 'employees' }}
                </p>
                <div v-if="reports.total" class="flex flex-wrap gap-2">
                    <Button as-child variant="outline">
                        <a :href="download.url({ query: filters })"
                            >Download CSV</a
                        >
                    </Button>
                    <Button
                        v-if="canDownloadWorkbook"
                        as-child
                        variant="outline"
                    >
                        <a
                            :href="
                                download.url({
                                    query: { ...filters, format: 'xlsx' },
                                })
                            "
                            >Download Form 48 XLSX</a
                        >
                    </Button>
                </div>
            </div>
            <p v-if="!reports.total" class="text-sm text-muted-foreground">
                No employees match these filters.
            </p>
            <details
                v-for="report in reports.data"
                :key="report.id"
                :open="!!filters.employee_id"
                class="space-y-4 rounded-lg border p-4"
            >
                <summary class="cursor-pointer font-semibold">
                    {{ report.name }} ({{ report.code }})
                </summary>
                <DailyTimeRecordTable
                    :rows="report.rows"
                    :show-full-date="
                        filters.date_from.slice(0, 7) !==
                        filters.date_to.slice(0, 7)
                    "
                />
                <p class="text-sm">{{ certification }}</p>
                <p class="text-sm font-medium">{{ report.name }}</p>
                <p class="text-sm">
                    Verified as to the prescribed office hours
                </p>
                <p class="text-sm">In Charge</p>
            </details>
            <PaginationLinks
                :links="reports.links"
                :from="reports.from"
                :to="reports.to"
                :total="reports.total"
            />
        </section>
    </div>
</template>
