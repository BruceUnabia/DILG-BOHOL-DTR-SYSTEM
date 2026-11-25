<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import UploadStatusBadge from '@/components/dtr/UploadStatusBadge.vue';
import { formatDateTime, formatMeters } from '@/lib/dtr';
import { index as corrections } from '@/routes/corrections';
import type { AttendanceRecord, ResourcePage } from '@/types/dtr';

defineProps<{ records: ResourcePage<AttendanceRecord> }>();
</script>

<template>
    <Head title="Attendance history" />

    <div class="space-y-4">
        <div>
            <h1 class="text-lg font-semibold">Attendance history</h1>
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

        <ul v-else class="space-y-2">
            <li
                v-for="record in records.data"
                :key="record.id"
                class="rounded-xl border bg-card p-3"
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
                        <p v-if="record.voided_at" class="text-xs text-red-600">
                            Voided: {{ record.void_reason }}
                        </p>
                    </div>
                    <GeofenceBadge
                        :status="record.geofence_status"
                        :simulated="record.is_simulated"
                    />
                </div>
                <div
                    class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                >
                    <span>
                        {{ record.workplace?.name }} ·
                        {{ formatMeters(record.distance_meters) }} away
                    </span>
                    <UploadStatusBadge
                        v-if="record.type === 'time_out'"
                        :status="record.photo?.upload_status"
                    />
                </div>
                <Link
                    v-if="!record.voided_at"
                    :href="corrections({ query: { record: record.id } })"
                    class="mt-2 inline-block text-xs text-primary underline-offset-4 hover:underline"
                >
                    Request a correction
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
