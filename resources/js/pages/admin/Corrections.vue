<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/dtr';
import { show as showRecord } from '@/routes/admin/attendance';
import { index, review } from '@/routes/admin/corrections';
import type { CorrectionRequest, ResourcePage } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Corrections', href: index() }] },
});

const props = defineProps<{
    requests: ResourcePage<CorrectionRequest>;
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

const effects: Record<string, string> = {
    missing_time_in:
        'Adds a new time-in (and time-out, if given) marked as a correction.',
    missing_time_out: 'Adds a time-out that closes the selected time-in.',
    incorrect_attendance:
        'Changes the effective time only. The official server time is kept.',
    duplicate_attendance:
        'Voids the record (and its pair). Nothing is deleted.',
};

function decide(
    request: CorrectionRequest,
    decision: 'approve' | 'reject' | 'return',
): void {
    router.post(
        review.url(request.id),
        { decision, notes: notes[request.id] || null },
        { preserveScroll: true },
    );
}
const auth = usePage().props.auth;
</script>

<template>
    <Head title="Correction requests" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Attendance correction requests
                </h1>
                <p class="text-sm text-muted-foreground">
                    Original values are preserved; every approved change is
                    written to the audit log.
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
                <option value="returned">Returned to Admin</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
            </select>
        </div>

        <p
            v-if="requests.data.length === 0"
            class="rounded-xl border bg-card p-8 text-center text-sm text-muted-foreground"
        >
            No correction requests.
        </p>

        <div
            v-for="request in requests.data"
            :key="request.id"
            class="rounded-xl border bg-card p-4"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="font-medium">{{ request.type_label }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ request.employee?.employee_code }} ·
                        {{ request.employee?.full_name }} · filed
                        {{ formatDateTime(request.created_at) }}
                    </p>
                </div>
                <RequestStatusBadge :status="request.status" />
            </div>

            <div class="mt-3 grid gap-4 md:grid-cols-2">
                <div class="rounded-lg bg-muted/50 p-3 text-sm">
                    <p
                        class="mb-1 text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Current record
                    </p>
                    <template v-if="request.attendance_record">
                        <p>
                            <Link
                                v-if="!auth.isOfficeAdmin"
                                :href="showRecord(request.attendance_record.id)"
                                class="font-mono text-primary hover:underline"
                            >
                                {{
                                    request.attendance_record.transaction_number
                                }}
                            </Link>
                            <span v-else class="font-mono">{{
                                request.attendance_record.transaction_number
                            }}</span>
                            · {{ request.attendance_record.type_label }}
                        </p>
                        <p>
                            Server time:
                            {{
                                formatDateTime(
                                    request.attendance_record.recorded_at,
                                )
                            }}
                        </p>
                        <p v-if="request.attendance_record.is_adjusted">
                            Effective:
                            {{
                                formatDateTime(
                                    request.attendance_record.effective_at,
                                )
                            }}
                        </p>
                        <GeofenceBadge
                            v-if="request.attendance_record.geofence_status"
                            class="mt-1"
                            :status="request.attendance_record.geofence_status"
                            :simulated="request.attendance_record.is_simulated"
                        />
                    </template>
                    <p v-else class="text-muted-foreground">
                        No existing record (new entry requested).
                    </p>
                </div>
                <div class="rounded-lg border border-dashed p-3 text-sm">
                    <p
                        class="mb-1 text-xs font-semibold text-muted-foreground uppercase"
                    >
                        Requested change
                    </p>
                    <p v-if="request.proposed_time">
                        Proposed time:
                        <strong>{{
                            formatDateTime(request.proposed_time)
                        }}</strong>
                    </p>
                    <p v-if="request.proposed_end_time">
                        Proposed time-out:
                        <strong>{{
                            formatDateTime(request.proposed_end_time)
                        }}</strong>
                    </p>
                    <p v-if="request.proposed_details">
                        Details: {{ request.proposed_details }}
                    </p>
                    <p class="mt-1">Reason: {{ request.reason }}</p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        If approved: {{ effects[request.type] }}
                    </p>
                </div>
            </div>

            <p v-if="request.endorser" class="text-xs text-muted-foreground">
                Endorsed by {{ request.endorser }} on
                {{ formatDateTime(request.endorsed_at) }}
                <span v-if="request.endorsement_notes">
                    · {{ request.endorsement_notes }}</span
                >
            </p>
            <p
                v-if="
                    request.status === 'approved' ||
                    request.status === 'rejected' ||
                    request.status === 'returned'
                "
                class="mt-3 text-sm text-muted-foreground"
            >
                {{
                    request.status === 'returned'
                        ? 'Returned by'
                        : 'Reviewed by'
                }}
                {{ request.reviewer ?? '—' }} on
                {{ formatDateTime(request.reviewed_at) }}
                <span v-if="request.review_notes"
                    >— {{ request.review_notes }}</span
                >
                <Link
                    v-if="
                        !auth.isOfficeAdmin &&
                        request.resulting_attendance_record_id
                    "
                    :href="showRecord(request.resulting_attendance_record_id)"
                    class="ml-1 text-primary hover:underline"
                >
                    View result
                </Link>
            </p>

            <div
                v-if="
                    (auth.isOfficeAdmin &&
                        ['pending', 'returned'].includes(request.status)) ||
                    (auth.isHumanResources && request.status === 'endorsed')
                "
                class="mt-3 flex flex-wrap gap-2"
            >
                <Input
                    v-model="notes[request.id]"
                    :placeholder="
                        auth.isHumanResources
                            ? 'Reason (required to return)'
                            : 'Note (optional)'
                    "
                    class="max-w-sm"
                />
                <Button
                    size="sm"
                    class="bg-emerald-600 text-white hover:bg-emerald-700"
                    @click="decide(request, 'approve')"
                    >{{ auth.isOfficeAdmin ? 'Endorse' : 'Approve' }}</Button
                >
                <Button
                    size="sm"
                    variant="destructive"
                    @click="decide(request, 'reject')"
                    >Reject</Button
                >
            </div>
        </div>

        <PaginationLinks
            :links="requests.meta.links"
            :from="requests.meta.from"
            :to="requests.meta.to"
            :total="requests.meta.total"
        />
    </div>
</template>
