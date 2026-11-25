<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { formatDateTime } from '@/lib/dtr';
import { index } from '@/routes/admin/audit-logs';
import type { Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Audit Log', href: index() }] },
});

defineProps<{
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
</script>

<template>
    <Head title="Audit log" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Audit log</h1>
            <p class="text-sm text-muted-foreground">
                Administrative changes with before and after values.
            </p>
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
