<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import StatusBadge, { type BadgeTone } from '@/components/dtr/StatusBadge.vue';
import { getInitials } from '@/composables/useInitials';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatShortDate, formatTime } from '@/lib/dtr';
import { show as showRecord } from '@/routes/admin/attendance';
import { index, review } from '@/routes/admin/corrections';
import type {
    CorrectionRequest,
    RequestStatus,
    ResourcePage,
} from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Corrections', href: index() }] },
});

const props = defineProps<{
    requests: ResourcePage<CorrectionRequest>;
    filters: { review: boolean; status?: string; record?: number | string };
}>();

const statuses = {
    pending: { label: 'Awaiting Review', tone: 'yellow' },
    endorsed: { label: 'Endorsed', tone: 'blue' },
    returned: { label: 'Returned for Review', tone: 'violet' },
    approved: { label: 'Approved', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
} satisfies Record<RequestStatus, { label: string; tone: BadgeTone }>;

const processing = ref<number | null>(null);
const status = ref(
    props.filters.review ? 'review' : (props.filters.status ?? ''),
);
const notes = reactive<Record<number, string>>({});

watch(status, (value) => {
    router.get(
        index.url(),
        {
            record: props.filters.record,
            status: value === 'review' ? undefined : value || undefined,
            review: value === 'review' ? 1 : undefined,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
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

function workDate(request: CorrectionRequest): string {
    return formatShortDate(
        request.attendance_record?.effective_at ?? request.proposed_time,
    );
}

function comparison(request: CorrectionRequest) {
    const record = request.attendance_record;
    const current = record?.effective_at;
    if (request.type === 'missing_time_in') {
        return [
            {
                field: 'Time in',
                current: null,
                requested: request.proposed_time,
            },
            {
                field: 'Time out',
                current: null,
                requested: request.proposed_end_time,
            },
        ];
    }
    if (request.type === 'missing_time_out') {
        return [
            { field: 'Time in', current, requested: current },
            {
                field: 'Time out',
                current: null,
                requested: request.proposed_time,
            },
        ];
    }
    return [
        {
            field: record?.type_label ?? 'Punch',
            current,
            requested: request.proposed_time,
        },
    ];
}

function decide(
    request: CorrectionRequest,
    decision: 'approve' | 'reject' | 'return',
): void {
    if (processing.value !== null) return;
    processing.value = request.id;
    router.post(
        review.url(request.id),
        { decision, notes: notes[request.id] || null },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = null;
            },
        },
    );
}
const auth = usePage().props.auth;
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Correction requests" />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Attendance corrections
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
                <option value="">All statuses</option>
                <option
                    v-if="
                        auth.isClusterHead ||
                        auth.isOfficeAdmin ||
                        auth.isHumanResources
                    "
                    value="review"
                >
                    Needs my review
                </option>
                <option v-for="(item, key) in statuses" :key="key" :value="key">
                    {{ item.label }}
                </option>
            </select>
        </div>

        <div
            v-if="filters.record"
            class="flex flex-wrap items-center gap-3 text-sm"
        >
            <span>Showing corrections for the linked attendance record.</span>
            <Link
                :href="index()"
                class="inline-flex min-h-11 items-center text-primary underline"
                >Show all corrections</Link
            >
        </div>
        <p
            v-if="requests.data.length === 0"
            class="rounded-xl border bg-card p-8 text-center text-sm text-muted-foreground"
        >
            {{
                filters.review
                    ? 'No corrections need your review.'
                    : 'No correction requests.'
            }}
        </p>

        <section
            v-else
            aria-label="Correction requests"
            class="divide-y overflow-hidden rounded-xl border bg-card text-sm"
        >
            <div
                aria-hidden="true"
                class="summary-row hidden bg-muted/60 py-3 text-xs font-semibold text-muted-foreground lg:grid"
            >
                <span>Employee</span><span>Work date</span><span>Request</span
                ><span>Status</span>
            </div>
            <details
                v-for="request in requests.data"
                :key="request.id"
                class="group"
            >
                <summary
                    class="summary-row grid cursor-pointer list-none grid-cols-[1fr_auto] items-center gap-y-2 py-4 group-open:bg-secondary hover:bg-secondary/50 focus-visible:-outline-offset-2 [&::-webkit-details-marker]:hidden"
                >
                    <span class="flex min-w-0 items-center gap-3">
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                            aria-hidden="true"
                            >{{
                                getInitials(request.employee?.full_name)
                            }}</span
                        >
                        <EmployeeIdentity
                            :name="request.employee?.full_name ?? 'Employee'"
                            :office="request.employee?.assigned_office"
                        />
                    </span>
                    <span
                        class="col-start-1 text-muted-foreground lg:col-auto lg:text-foreground"
                        ><span class="lg:sr-only">Work date · </span
                        >{{ workDate(request) }}</span
                    >
                    <span class="col-start-1 font-medium lg:col-auto">{{
                        request.type_label
                    }}</span>
                    <StatusBadge
                        class="col-start-1 w-fit lg:col-auto"
                        :tone="statuses[request.status].tone"
                        :label="statuses[request.status].label"
                    />
                    <ChevronDown
                        class="col-start-2 row-start-1 size-5 text-muted-foreground group-open:rotate-180 motion-safe:transition-transform lg:col-auto lg:row-auto"
                        aria-hidden="true"
                    />
                </summary>
                <div
                    class="dilg-tab-panel-enter space-y-4 p-3 wrap-anywhere sm:p-5"
                >
                    <div class="grid gap-5 xl:grid-cols-2">
                        <div class="min-w-0 space-y-3">
                            <table
                                class="w-full table-fixed text-left text-xs sm:text-sm"
                            >
                                <caption class="sr-only">
                                    Attendance comparison
                                </caption>
                                <thead class="bg-muted text-muted-foreground">
                                    <tr>
                                        <th class="p-2">Field</th>
                                        <th class="p-2">Current</th>
                                        <th class="p-2">Requested</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr
                                        v-for="row in comparison(request)"
                                        :key="row.field"
                                    >
                                        <th scope="row" class="p-2 font-medium">
                                            {{ row.field }}
                                        </th>
                                        <td class="p-2">
                                            {{ formatTime(row.current) }}
                                        </td>
                                        <td
                                            class="p-2 font-semibold text-primary"
                                        >
                                            <template
                                                v-if="
                                                    request.type ===
                                                    'duplicate_attendance'
                                                "
                                                >Void record</template
                                            >
                                            <template v-else
                                                >{{ formatTime(row.requested)
                                                }}<span
                                                    v-if="
                                                        row.requested &&
                                                        formatShortDate(
                                                            row.requested,
                                                        ) !== workDate(request)
                                                    "
                                                    class="block text-xs"
                                                    >{{
                                                        formatShortDate(
                                                            row.requested,
                                                        )
                                                    }}</span
                                                ></template
                                            >
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <div
                                v-if="request.attendance_record"
                                class="space-y-1 text-xs text-muted-foreground"
                            >
                                <Link
                                    v-if="
                                        !auth.isOfficeAdmin &&
                                        !auth.isClusterHead
                                    "
                                    :href="
                                        showRecord(request.attendance_record.id)
                                    "
                                    class="font-mono text-primary underline"
                                    >{{
                                        request.attendance_record
                                            .transaction_number
                                    }}</Link
                                >
                                <span v-else>{{
                                    request.attendance_record.transaction_number
                                }}</span>
                                <p>
                                    Server time ·
                                    {{
                                        formatDateTime(
                                            request.attendance_record
                                                .recorded_at,
                                        )
                                    }}
                                </p>
                                <p v-if="request.attendance_record.is_adjusted">
                                    Effective ·
                                    {{
                                        formatDateTime(
                                            request.attendance_record
                                                .effective_at,
                                        )
                                    }}
                                </p>
                                <GeofenceBadge
                                    v-if="
                                        request.attendance_record
                                            .geofence_status
                                    "
                                    :status="
                                        request.attendance_record
                                            .geofence_status
                                    "
                                />
                            </div>
                            <p
                                v-if="
                                    !['approved', 'rejected'].includes(
                                        request.status,
                                    )
                                "
                                class="text-xs text-muted-foreground"
                            >
                                If approved · {{ effects[request.type] }}
                            </p>
                        </div>
                        <div class="space-y-2 xl:border-l xl:pl-5">
                            <p>
                                <strong class="block">Reason</strong
                                >{{ request.reason }}
                            </p>
                            <p v-if="request.proposed_details">
                                {{ request.proposed_details }}
                            </p>
                            <p class="text-muted-foreground">
                                Filed · {{ formatDateTime(request.created_at) }}
                            </p>
                            <p v-if="request.endorser">
                                Endorsed by {{ request.endorser }} ·
                                {{ formatDateTime(request.endorsed_at)
                                }}<span
                                    v-if="request.endorsement_notes"
                                    class="block text-muted-foreground"
                                    >{{ request.endorsement_notes }}</span
                                >
                            </p>
                            <p
                                v-if="
                                    [
                                        'approved',
                                        'rejected',
                                        'returned',
                                    ].includes(request.status)
                                "
                            >
                                {{
                                    request.status === 'returned'
                                        ? 'Returned'
                                        : 'Reviewed'
                                }}
                                by {{ request.reviewer ?? '—' }} ·
                                {{ formatDateTime(request.reviewed_at) }}
                                <span
                                    v-if="request.review_notes"
                                    class="block text-muted-foreground"
                                    >{{ request.review_notes }}</span
                                >
                                <Link
                                    v-if="
                                        !auth.isOfficeAdmin &&
                                        !auth.isClusterHead &&
                                        request.resulting_attendance_record_id
                                    "
                                    :href="
                                        showRecord(
                                            request.resulting_attendance_record_id,
                                        )
                                    "
                                    class="block text-primary underline"
                                    >View result</Link
                                >
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="request.can_review"
                        class="flex flex-wrap items-center gap-3 border-t pt-4"
                    >
                        <label
                            class="flex flex-1 basis-64 flex-wrap items-center gap-2 font-medium"
                            >Review note<Input
                                v-model="notes[request.id]"
                                maxlength="255"
                                :placeholder="
                                    request.can_return
                                        ? 'Reason (required to return)'
                                        : 'Optional'
                                "
                                class="min-w-0 flex-1 basis-44"
                        /></label>
                        <div class="flex gap-2">
                            <Button
                                variant="outline"
                                class="text-red-700 dark:text-red-300"
                                :disabled="processing !== null"
                                @click="decide(request, 'reject')"
                                >Reject</Button
                            >
                            <Button
                                :disabled="processing !== null"
                                @click="decide(request, 'approve')"
                                >{{
                                    auth.isOfficeAdmin ? 'Endorse' : 'Approve'
                                }}</Button
                            >
                            <Button
                                v-if="request.can_return"
                                variant="outline"
                                :disabled="
                                    processing !== null ||
                                    !notes[request.id]?.trim()
                                "
                                @click="decide(request, 'return')"
                                >Return</Button
                            >
                        </div>
                    </div>
                </div>
            </details>
        </section>
        <PaginationLinks
            :links="requests.meta.links"
            :from="requests.meta.from"
            :to="requests.meta.to"
            :total="requests.meta.total"
        />
    </div>
</template>

<style scoped>
.summary-row {
    padding-inline: 1rem;
    column-gap: 1rem;
}
@media (min-width: 64rem) {
    .summary-row {
        grid-template-columns:
            minmax(0, 1.4fr) minmax(7rem, 0.8fr) minmax(0, 1fr)
            10.5rem 1.25rem;
    }
}
</style>
