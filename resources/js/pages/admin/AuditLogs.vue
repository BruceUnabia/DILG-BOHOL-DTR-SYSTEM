<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AuditEntry from '@/components/dtr/AuditEntry.vue';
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
    actions: Record<string, string>;
    logs: Paginated<{
        id: number;
        action: string;
        message: string;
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
const { busy, error, retry, retryable } = useAutoFilters(
    index.url(),
    () => ({ ...form }),
    {
        only: ['filters', 'logs'],
    },
);
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Audit log" />
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Audit log</h1>
            <p class="text-sm text-muted-foreground">
                Select an activity to review its recorded details.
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
                    <option value="pc">PC (Program Coordinator)</option>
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
                        v-for="(label, action) in actions"
                        :key="action"
                        :value="action"
                    >
                        {{ label }}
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
            <FilterFeedback
                :busy="busy"
                :error="error"
                :retryable="retryable"
                @retry="retry"
            />
        </div>

        <template v-if="!busy && !error"
            ><div class="overflow-hidden rounded-xl border bg-card">
                <table
                    class="w-full text-left text-sm max-lg:block lg:table-fixed"
                >
                    <thead
                        class="bg-muted/50 text-xs text-muted-foreground max-lg:sr-only"
                    >
                        <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:font-medium">
                            <th scope="col" class="w-52">Time</th>
                            <th scope="col" class="w-[20%]">Performed by</th>
                            <th scope="col">Activity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y max-lg:block">
                        <tr v-if="!logs.data.length" class="max-lg:block">
                            <td
                                colspan="3"
                                class="p-8 text-center text-muted-foreground max-lg:block"
                            >
                                No matching activity.
                            </td>
                        </tr>
                        <tr
                            v-for="log in logs.data"
                            :key="log.id"
                            class="align-top hover:bg-muted/20 max-lg:grid max-lg:gap-1 max-lg:p-4 lg:[&>td]:px-4"
                        >
                            <td
                                class="text-xs text-muted-foreground tabular-nums lg:py-4"
                            >
                                <time :datetime="log.created_at">{{
                                    formatDateTime(log.created_at)
                                }}</time>
                            </td>
                            <td class="font-medium wrap-anywhere lg:py-4">
                                {{ log.user ?? 'System' }}
                            </td>
                            <td class="min-w-0 lg:py-1.5">
                                <AuditEntry :log="log" />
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
        </template>
    </div>
</template>
