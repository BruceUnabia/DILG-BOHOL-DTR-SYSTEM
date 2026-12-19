<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { formatDateTime } from '@/lib/dtr';
import { index as corrections } from '@/routes/corrections';
import type { AttendanceSummary, ResourcePage } from '@/types/dtr';

defineProps<{ records: ResourcePage<AttendanceSummary> }>();
</script>

<template>
    <div class="space-y-4">
        <Head title="Attendance history" />
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Attendance history
            </h1>
            <p class="text-sm text-muted-foreground">
                Official times are recorded by the server.
            </p>
        </div>

        <p
            v-if="records.data.length === 0"
            class="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground"
        >
            No attendance records yet.
        </p>

        <ul v-else class="divide-y overflow-hidden rounded-xl border bg-card">
            <li
                v-for="record in records.data"
                :key="record.id"
                class="p-4 wrap-anywhere"
                :class="record.voided_at ? 'opacity-60' : ''"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="font-medium">
                            {{ record.type_label }}
                            <span
                                class="font-mono text-xs text-muted-foreground"
                                >{{ record.transaction_number }}</span
                            >
                        </p>
                        <p class="text-sm">
                            {{ formatDateTime(record.recorded_at) }}
                        </p>
                        <p
                            v-if="record.is_adjusted"
                            class="text-xs text-sky-700 dark:text-sky-300"
                        >
                            Adjusted to
                            {{ formatDateTime(record.effective_at) }}
                        </p>
                        <p
                            v-if="record.source === 'correction'"
                            class="text-xs text-muted-foreground"
                        >
                            Added by approved correction
                        </p>
                        <p
                            v-if="record.voided_at"
                            class="text-xs text-red-700 dark:text-red-300"
                        >
                            Voided
                        </p>
                    </div>
                </div>
                <p
                    v-if="record.workplace"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    {{ record.workplace.name }}
                </p>
                <Link
                    v-if="!record.voided_at"
                    :href="
                        corrections({
                            query: {
                                record: record.id,
                                type: record.missing_time_out
                                    ? 'missing_time_out'
                                    : undefined,
                            },
                        })
                    "
                    class="mt-1 inline-flex min-h-11 items-center text-sm text-primary underline-offset-4 hover:underline"
                >
                    {{
                        record.missing_time_out
                            ? 'Request missing time-out'
                            : 'Request a correction'
                    }}
                </Link>
            </li>
        </ul>

        <PaginationLinks
            :links="records.meta.links"
            :from="records.meta.from"
            :to="records.meta.to"
            :total="records.meta.total"
        />
    </div>
</template>
