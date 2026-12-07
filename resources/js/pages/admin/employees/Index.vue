<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { index as attendance } from '@/routes/admin/attendance';
import { create, edit, index } from '@/routes/admin/employees';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employees', href: index() }] },
});

defineProps<{
    officeAccounts: {
        id: number;
        name: string;
        email: string;
        role: string;
        workplace: string | null;
    }[];
    employees: {
        id: number;
        employee_code: string;
        full_name: string;
        email: string | null;
        position: string | null;
        department: string | null;
        workplace: string | null;
        is_active: boolean;
        attendance_records_count: number;
    }[];
}>();
</script>

<template>
    <Head title="Accounts" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">Accounts</h1>
            </div>
            <Button as-child
                ><Link :href="create()"><UserPlus /> New account</Link></Button
            >
        </div>

        <section
            v-if="officeAccounts.length"
            class="rounded-xl border bg-card p-4"
        >
            <h2 class="mb-2 font-semibold">
                Office Admins and Provincial Directors
            </h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="account in officeAccounts"
                    :key="account.id"
                    class="flex flex-wrap gap-x-3 py-2"
                >
                    <span class="font-medium">{{ account.name }}</span>
                    <span>{{ account.role }}</span>
                    <span v-if="account.workplace">{{
                        account.workplace
                    }}</span>
                    <span class="text-muted-foreground">{{
                        account.email
                    }}</span>
                </li>
            </ul>
        </section>
        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">ID</th>
                        <th class="px-3 py-2 font-medium">Name</th>
                        <th class="px-3 py-2 font-medium">Email</th>
                        <th class="px-3 py-2 font-medium">Position</th>
                        <th class="px-3 py-2 font-medium">Workplace</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Records
                        </th>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="px-3 py-2">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="employees.length === 0">
                        <td
                            colspan="8"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No employees yet.
                        </td>
                    </tr>
                    <tr
                        v-for="employee in employees"
                        :key="employee.id"
                        class="hover:bg-muted/30"
                    >
                        <td class="px-3 py-2 font-mono">
                            {{ employee.employee_code }}
                        </td>
                        <td class="px-3 py-2 font-medium">
                            {{ employee.full_name }}
                        </td>
                        <td class="px-3 py-2">{{ employee.email ?? '—' }}</td>
                        <td class="px-3 py-2">
                            {{ employee.position ?? '—' }}
                            <span
                                v-if="employee.department"
                                class="text-xs text-muted-foreground"
                                >· {{ employee.department }}</span
                            >
                        </td>
                        <td class="px-3 py-2">
                            {{ employee.workplace ?? '—' }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            <Link
                                :href="
                                    attendance({
                                        query: {
                                            search: employee.employee_code,
                                        },
                                    })
                                "
                                class="text-primary tabular-nums hover:underline"
                            >
                                {{ employee.attendance_records_count }}
                            </Link>
                        </td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :tone="employee.is_active ? 'green' : 'gray'"
                                :label="
                                    employee.is_active ? 'Active' : 'Inactive'
                                "
                            />
                        </td>
                        <td class="px-3 py-2 text-right">
                            <Button variant="ghost" size="sm" as-child
                                ><Link :href="edit(employee.id)"
                                    >Edit</Link
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
