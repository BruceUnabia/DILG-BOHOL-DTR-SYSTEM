<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { download, index } from '@/routes/admin/daily-time-record';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Daily Time Record', href: index() }] },
});

type Day = {
    day: number;
    punches: [string, string, string, string];
    morning: string | null;
    afternoon: string | null;
    fullDay: string | null;
};

defineProps<{
    employees: { id: number; full_name: string; employee_code: string }[];
    selection: {
        employee_id: number;
        name: string;
        date_from: string;
        date_to: string;
        period: string;
        rows: Day[];
    } | null;
    certification: string;
    today: string;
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
                    :value="selection?.employee_id ?? ''"
                    required
                >
                    <option value="" disabled>Select an employee</option>
                    <option
                        v-for="employee in employees"
                        :key="employee.id"
                        :value="employee.id"
                    >
                        {{ employee.full_name }} ({{ employee.employee_code }})
                    </option>
                </select>
            </label>
            <label class="grid gap-1 text-sm">
                Start date
                <Input
                    name="date_from"
                    type="date"
                    :default-value="
                        selection?.date_from ?? today.slice(0, 8) + '01'
                    "
                    required
                />
            </label>
            <label class="grid gap-1 text-sm">
                End date
                <Input
                    name="date_to"
                    type="date"
                    :default-value="selection?.date_to ?? today"
                    required
                />
            </label>
            <Button type="submit" :disabled="processing">Review DTR</Button>
            <p
                v-if="Object.keys(errors).length"
                class="w-full text-sm text-destructive"
            >
                {{ errors.employee_id || errors.date_from || errors.date_to }}
            </p>
        </Form>

        <section v-if="selection" class="space-y-5 rounded-lg border p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-sm text-muted-foreground">
                        Civil Service Form No. 48
                    </p>
                    <h2 class="text-xl font-semibold">{{ selection.name }}</h2>
                    <p>{{ selection.period }}</p>
                </div>
                <Button as-child variant="outline">
                    <a
                        :href="
                            download.url({
                                query: {
                                    employee_id: selection.employee_id,
                                    date_from: selection.date_from,
                                    date_to: selection.date_to,
                                },
                            })
                        "
                        >Download CSV</a
                    >
                </Button>
            </div>
            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-[38rem] border-collapse text-center text-sm [&_td]:border [&_td]:p-2 [&_th]:border [&_th]:p-2"
                >
                    <thead class="bg-muted">
                        <tr>
                            <th rowspan="2">Day</th>
                            <th colspan="2" scope="colgroup">A.M.</th>
                            <th colspan="2" scope="colgroup">P.M.</th>
                            <th colspan="2" scope="colgroup">Undertime</th>
                        </tr>
                        <tr>
                            <th>Arrival</th>
                            <th>Departure</th>
                            <th>Arrival</th>
                            <th>Departure</th>
                            <th>Hours</th>
                            <th>Minutes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, rowIndex) in selection.rows"
                            :key="rowIndex"
                        >
                            <th scope="row">{{ row.day }}</th>
                            <td v-if="row.fullDay" colspan="4">
                                {{ row.fullDay }}
                            </td>
                            <template v-else>
                                <td v-if="row.morning" colspan="2">
                                    {{ row.morning }}
                                </td>
                                <template v-else
                                    ><td>{{ row.punches[0] }}</td>
                                    <td>{{ row.punches[1] }}</td></template
                                >
                                <td v-if="row.afternoon" colspan="2">
                                    {{ row.afternoon }}
                                </td>
                                <template v-else
                                    ><td>{{ row.punches[2] }}</td>
                                    <td>{{ row.punches[3] }}</td></template
                                >
                            </template>
                            <td></td>
                            <td></td>
                        </tr>
                        <tr>
                            <th colspan="5" class="text-right">TOTAL</th>
                            <td></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-sm">{{ certification }}</p>
            <p class="text-sm font-medium">{{ selection.name }}</p>
            <p class="text-sm">Verified as to the prescribed office hours</p>
            <p class="text-sm">In Charge</p>
        </section>
    </div>
</template>
