<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatShortDate } from '@/lib/dtr';
import { index, review } from '@/routes/admin/outside-work';
import type { Paginated, RequestStatus } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Official Business', href: index() }] },
});

type OutsideWorkRow = {
    id: number;
    employee: string;
    activity_name: string;
    reason: string;
    work_date: string;
    period: string;
    endorser: string | null;
    endorsed_at: string | null;
    endorsement_notes: string | null;
    location: string;
    remarks: string | null;
    status: RequestStatus;
    review_notes: string | null;
    reviewer: string | null;
    created_at: string | null;
};

const props = defineProps<{
    records: Paginated<OutsideWorkRow>;
    filters: { status?: string };
}>();

const status = ref(props.filters.status ?? '');
const notes = reactive<Record<number, string>>({});

watch(status, (value) => {
    router.get(index.url(), value ? { status: value } : {}, {
        preserveState: true,
        replace: true,
    });
});

function decide(record: OutsideWorkRow, decision: 'approve' | 'reject'): void {
    router.post(
        review.url(record.id),
        { decision, notes: notes[record.id] || null },
        { preserveScroll: true },
    );
}
const auth = usePage().props.auth;
</script>

<template>
    <Head title="Outside work" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Official Business (OW) submissions
                </h1>
                <p class="text-sm text-muted-foreground">
                    Official work done away from the workplace.
                </p>
            </div>
            <select
                v-model="status"
                class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                aria-label="Status"
            >
                <option value="">All</option>
                <option value="pending">Pending</option>
                <option value="endorsed">Awaiting HR</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
            </select>
        </div>

        <p
            v-if="records.data.length === 0"
            class="rounded-xl border bg-card p-8 text-center text-sm text-muted-foreground"
        >
            No submissions.
        </p>

        <div
            v-for="record in records.data"
            :key="record.id"
            class="rounded-xl border bg-card p-4"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="font-medium">{{ record.activity_name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ record.employee }}
                    </p>
                </div>
                <RequestStatusBadge :status="record.status" />
            </div>
            <dl
                class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[auto_1fr]"
            >
                <dt class="text-muted-foreground">When</dt>
                <dd>
                    {{ formatShortDate(record.work_date) }},
                    {{ record.period }}
                </dd>
                <dt class="text-muted-foreground">Location</dt>
                <dd>{{ record.location }}</dd>
                <dt class="text-muted-foreground">Reason</dt>
                <dd>{{ record.reason }}</dd>
                <template v-if="record.remarks">
                    <dt class="text-muted-foreground">Remarks</dt>
                    <dd>{{ record.remarks }}</dd>
                </template>
                <dt class="text-muted-foreground">Submitted</dt>
                <dd>{{ formatDateTime(record.created_at) }}</dd>
                <template v-if="record.endorser">
                    <dt class="text-muted-foreground">Endorsed by</dt>
                    <dd>
                        {{ record.endorser }} ·
                        {{ formatDateTime(record.endorsed_at) }}
                        <span v-if="record.endorsement_notes">
                            · {{ record.endorsement_notes }}</span
                        >
                    </dd>
                </template>
                <template v-if="record.reviewer">
                    <dt class="text-muted-foreground">Reviewed by</dt>
                    <dd>
                        {{ record.reviewer }}
                        <span v-if="record.review_notes"
                            >— {{ record.review_notes }}</span
                        >
                    </dd>
                </template>
            </dl>
            <div
                v-if="
                    (auth.isOfficeAdmin && record.status === 'pending') ||
                    (auth.isHumanResources && record.status === 'endorsed')
                "
                class="mt-3 flex flex-wrap gap-2"
            >
                <Input
                    v-model="notes[record.id]"
                    placeholder="Note (optional)"
                    class="max-w-sm"
                />
                <Button
                    size="sm"
                    class="bg-emerald-600 text-white hover:bg-emerald-700"
                    @click="decide(record, 'approve')"
                    >{{ auth.isOfficeAdmin ? 'Endorse' : 'Approve' }}</Button
                >
                <Button
                    size="sm"
                    variant="destructive"
                    @click="decide(record, 'reject')"
                    >Reject</Button
                >
            </div>
        </div>

        <PaginationLinks
            :links="records.links"
            :from="records.from"
            :to="records.to"
            :total="records.total"
        />
    </div>
</template>
