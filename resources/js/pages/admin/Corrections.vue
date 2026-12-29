<script setup lang="ts">
import RequestTable from '@/components/dtr/RequestTable.vue';
import type { RequestFilters as HistoryFilters } from '@/types/dtr';
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import RequestReviewDialog from '@/components/dtr/RequestReviewDialog.vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { formatDateTime, formatShortDate, formatTime } from '@/lib/dtr';
import { show as showRecord } from '@/routes/admin/attendance';
import { index, review } from '@/routes/admin/corrections';
import type { CorrectionRequest, ResourcePage } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Corrections', href: index() }] },
});

defineProps<{
    requests: ResourcePage<CorrectionRequest>;
    filters: HistoryFilters;
    reviewCount: number | null;
    workplaces: { id: number; name: string }[];
}>();

function originalTime(request: CorrectionRequest) {
    const saved = request.original_values?.effective_at;
    return typeof saved === 'string'
        ? saved
        : request.attendance_record?.effective_at;
}

function workDate(request: CorrectionRequest) {
    return formatShortDate(
        request.work_date ?? originalTime(request) ?? request.proposed_time,
    );
}

function comparison(request: CorrectionRequest) {
    const record = request.attendance_record;
    const current = originalTime(request);
    if (
        request.type === 'duplicate_attendance' &&
        request.paired_time &&
        record
    ) {
        const isArrival = record.type === 'time_in';
        return [
            {
                field: 'Time in',
                current: isArrival ? current : request.paired_time,
                requested: null,
            },
            {
                field: 'Time out',
                current: isArrival ? request.paired_time : current,
                requested: null,
            },
        ];
    }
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
        ].filter((row) => row.requested);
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
            field: record?.type_label ?? 'Attendance entry',
            current,
            requested: request.proposed_time,
        },
    ];
}

const auth = usePage().props.auth;
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head title="Correction requests" />
        <h1 class="text-xl font-semibold tracking-tight">
            Attendance corrections
        </h1>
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
        <RequestTable
            :url="index.url()"
            :filters="filters"
            :pagination="requests.meta"
            corrections
            :review-count="reviewCount"
            :workplaces="workplaces"
        >
            <tr v-for="request in requests.data" :key="request.id">
                <th scope="row" class="font-normal">
                    <EmployeeIdentity
                        show-initials
                        :name="request.employee?.full_name ?? 'Employee'"
                        :office="request.employee?.assigned_office"
                        :code="request.employee?.employee_code"
                    />
                </th>
                <td>
                    {{ workDate(request)
                    }}<span class="block text-xs text-muted-foreground"
                        >Filed {{ formatShortDate(request.created_at) }}</span
                    >
                </td>
                <td>
                    <p class="font-semibold">{{ request.type_label }}</p>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        <template v-if="request.type === 'duplicate_attendance'"
                            >{{ request.attendance_record?.type_label }} ·
                            {{ formatTime(originalTime(request)) }}</template
                        >
                        <template v-else>
                            <template
                                v-if="request.type === 'incorrect_attendance'"
                                >{{ formatTime(originalTime(request)) }} →
                            </template>
                            {{ formatTime(request.proposed_time)
                            }}<template v-if="request.proposed_end_time">
                                –
                                {{
                                    formatTime(request.proposed_end_time)
                                }}</template
                            >
                        </template>
                    </p>
                </td>
                <td>
                    <RequestStatusBadge :status="request.status" />
                </td>
                <td>
                    <RequestReviewDialog
                        :request="request"
                        :title="request.type_label"
                        :employee="request.employee?.full_name ?? 'Employee'"
                        :code="request.employee?.employee_code"
                        :office="request.employee?.assigned_office"
                        :work-date="workDate(request)"
                        :url="review.url(request.id)"
                        :approve-label="
                            auth.isOfficeAdmin ? 'Endorse' : 'Approve'
                        "
                    >
                        <template #status>
                            <RequestStatusBadge :status="request.status" />
                        </template>
                        <section>
                            <h3 class="mb-2 font-semibold">
                                Work date · {{ workDate(request) }}
                            </h3>
                            <div class="overflow-hidden rounded-lg border">
                                <table
                                    class="w-full table-fixed text-left text-[13px] tabular-nums sm:text-sm"
                                >
                                    <caption class="sr-only">
                                        Attendance at filing and requested
                                        changes
                                    </caption>
                                    <thead
                                        class="bg-muted text-xs text-muted-foreground"
                                    >
                                        <tr>
                                            <th class="p-2.5">Entry</th>
                                            <th class="p-2.5">Original</th>
                                            <th class="p-2.5">Requested</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="row in comparison(request)"
                                            :key="row.field"
                                            class="border-t"
                                        >
                                            <th
                                                scope="row"
                                                class="p-2.5 font-medium"
                                            >
                                                {{ row.field }}
                                            </th>
                                            <td class="p-2.5">
                                                {{
                                                    row.current
                                                        ? formatTime(
                                                              row.current,
                                                          )
                                                        : 'Missing'
                                                }}
                                                <span
                                                    v-if="
                                                        row.current &&
                                                        formatShortDate(
                                                            row.current,
                                                        ) !== workDate(request)
                                                    "
                                                    class="block text-xs"
                                                >
                                                    {{
                                                        formatShortDate(
                                                            row.current,
                                                        )
                                                    }}
                                                </span>
                                            </td>
                                            <td
                                                class="p-2.5"
                                                :class="
                                                    row.current !==
                                                    row.requested
                                                        ? 'bg-amber-50 font-bold text-stone-900 dark:bg-amber-400/10 dark:text-amber-100'
                                                        : ''
                                                "
                                            >
                                                <template
                                                    v-if="
                                                        request.type ===
                                                        'duplicate_attendance'
                                                    "
                                                    >Void entry</template
                                                >
                                                <template v-else
                                                    >{{
                                                        formatTime(
                                                            row.requested,
                                                        )
                                                    }}<span
                                                        v-if="
                                                            row.requested &&
                                                            formatShortDate(
                                                                row.requested,
                                                            ) !==
                                                                workDate(
                                                                    request,
                                                                )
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
                            </div>
                            <p
                                v-if="request.type === 'duplicate_attendance'"
                                class="mt-2 text-sm text-muted-foreground"
                            >
                                {{
                                    request.paired_time
                                        ? 'This correction covers both entries in the shift.'
                                        : 'Voiding this entry also voids its paired entry, if present.'
                                }}
                            </p>
                        </section>
                        <section>
                            <h3 class="mb-1 font-semibold">
                                Employee’s reason
                            </h3>
                            <p class="whitespace-pre-wrap">
                                {{ request.reason }}
                            </p>
                        </section>
                        <div
                            v-if="request.attendance_record"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <Link
                                v-if="
                                    !auth.isOfficeAdmin && !auth.isClusterHead
                                "
                                :href="showRecord(request.attendance_record.id)"
                                class="font-semibold text-primary underline"
                                >{{
                                    request.attendance_record.transaction_number
                                }}</Link
                            >
                            <span v-else>{{
                                request.attendance_record.transaction_number
                            }}</span>
                            <span
                                >Recorded by server
                                {{
                                    formatDateTime(
                                        request.attendance_record.recorded_at,
                                    )
                                }}</span
                            >
                            <GeofenceBadge
                                v-if="request.attendance_record.geofence_status"
                                :status="
                                    request.attendance_record.geofence_status
                                "
                            />
                        </div>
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
                            class="block font-semibold text-primary underline"
                            >View corrected attendance</Link
                        >
                    </RequestReviewDialog>
                </td>
            </tr>
        </RequestTable>
    </div>
</template>
