<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { formatDateTime } from '@/lib/dtr';
import { index } from '@/routes/admin/audit-logs';
import type { Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Audit Log', href: index() }] },
});

const props = defineProps<{
    filters: {
        actor_role: string;
        user_id?: number;
        workplace_id?: number;
        action?: string;
        date_from?: string;
        date_to?: string;
    } | null;
    actors: { id: number; name: string }[];
    workplaces: { id: number; name: string }[];
    actions: string[];
    logs: Paginated<{
        id: number;
        action: string;
        user: string | null;
        subject: string | null;
        old_values: Record<string, unknown> | null;
        new_values: Record<string, unknown> | null;
        ip_address: string | null;
        created_at: string;
    }>;
}>();
const form = reactive({
    actor_role: props.filters?.actor_role ?? 'all',
    user_id: props.filters?.user_id ?? '',
    workplace_id: props.filters?.workplace_id ?? '',
    action: props.filters?.action ?? '',
    date_from: props.filters?.date_from ?? '',
    date_to: props.filters?.date_to ?? '',
});
const { busy, error } = useAutoFilters(index.url(), () => ({ ...form }), {
    only: ['filters', 'logs'],
});
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Audit log" />
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Audit log</h1>
            <p class="text-sm text-muted-foreground">
                Administrative changes with before and after values.
            </p>
        </div>

        <div
            v-if="filters"
            class="grid items-end gap-3 rounded-xl border bg-card p-4 text-sm font-medium sm:grid-cols-2 xl:grid-cols-4 [&_label]:min-w-0 [&_select]:w-full [&_select]:font-normal"
        >
            <label class="grid gap-1 text-sm"
                >Actor role
                <select
                    name="actor_role"
                    class="h-9 rounded-md border bg-background px-2"
                    v-model="form.actor_role"
                >
                    <option value="all">All roles</option>
                    <option value="hr">HR</option>
                    <option value="pd">Provincial Director</option>
                    <option value="cluster_head">Cluster Head</option>
                    <option value="field_officer">Field Officer</option>
                    <option value="opd">OPD</option>
                    <option value="admin">Office Admin</option>
                    <option value="employee">Employee</option>
                </select>
            </label>
            <label class="grid gap-1 text-sm"
                >Actor
                <select
                    name="user_id"
                    class="h-9 rounded-md border bg-background px-2"
                    v-model="form.user_id"
                >
                    <option value="">All actors</option>
                    <option
                        v-for="actor in actors"
                        :key="actor.id"
                        :value="actor.id"
                    >
                        {{ actor.name }}
                    </option>
                </select>
            </label>
            <label class="grid gap-1 text-sm"
                >Workplace
                <select
                    name="workplace_id"
                    class="h-9 rounded-md border bg-background px-2"
                    v-model="form.workplace_id"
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
            <label class="grid gap-1 text-sm"
                >Action
                <select
                    name="action"
                    class="h-9 rounded-md border bg-background px-2"
                    v-model="form.action"
                >
                    <option value="">All actions</option>
                    <option
                        v-for="action in actions"
                        :key="action"
                        :value="action"
                    >
                        {{ action }}
                    </option>
                </select>
            </label>
            <label class="grid gap-1 text-sm"
                >From
                <Input name="date_from" type="date" v-model="form.date_from"
            /></label>
            <label class="grid gap-1 text-sm"
                >To <Input name="date_to" type="date" v-model="form.date_to"
            /></label>
            <Button as-child variant="outline"
                ><Link :href="index()">Reset</Link></Button
            >
            <FilterFeedback :busy="busy" :error="error" />
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Time</th>
                        <th class="px-3 py-2 font-medium">Action</th>
                        <th class="px-3 py-2 font-medium">By</th>
                        <th class="px-3 py-2 font-medium">Subject</th>
                        <th class="px-3 py-2 font-medium">Before</th>
                        <th class="px-3 py-2 font-medium">After</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="logs.data.length === 0">
                        <td
                            colspan="6"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            Nothing logged yet.
                        </td>
                    </tr>
                    <tr
                        v-for="log in logs.data"
                        :key="log.id"
                        class="align-top"
                    >
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ formatDateTime(log.created_at) }}
                        </td>
                        <td class="px-3 py-2 font-mono text-xs">
                            {{ log.action }}
                        </td>
                        <td class="px-3 py-2">{{ log.user ?? 'system' }}</td>
                        <td class="px-3 py-2 text-xs">
                            {{ log.subject ?? '—' }}
                        </td>
                        <td
                            class="max-w-72 px-3 py-2 font-mono text-[11px] break-all text-muted-foreground"
                        >
                            {{
                                log.old_values
                                    ? JSON.stringify(log.old_values)
                                    : ''
                            }}
                        </td>
                        <td
                            class="max-w-72 px-3 py-2 font-mono text-[11px] break-all"
                        >
                            {{
                                log.new_values
                                    ? JSON.stringify(log.new_values)
                                    : ''
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationLinks
            :links="logs.links"
            :from="logs.from"
            :to="logs.to"
            :total="logs.total"
        />
    </div>
</template>
