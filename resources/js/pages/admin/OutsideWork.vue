<script setup lang="ts">
import RequestTable from '@/components/dtr/RequestTable.vue';
import type { RequestFilters as HistoryFilters } from '@/types/dtr';
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import RequestReviewDialog from '@/components/dtr/RequestReviewDialog.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { formatDateTime, formatShortDate } from '@/lib/dtr';
import { index, review } from '@/routes/admin/outside-work';
import { download } from '@/routes/admin/outside-work/attachments';
import type { OfficialBusinessStatus, Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Official Business', href: index() }] },
});

type OutsideWorkRow = {
    id: number;
    employee: string;
    employee_code: string;
    assigned_office: string | null;
    activity_name: string;
    reason: string;
    work_date: string;
    work_end_date: string | null;
    period: string;
    endorser: string | null;
    endorsed_at: string | null;
    endorsement_notes: string | null;
    location: string;
    status: OfficialBusinessStatus;
    review_stage: string | null;
    reviewed_at: string | null;
    can_review: boolean;
    can_return: boolean;
    review_notes: string | null;
    attachments: { id: number; name: string; size: number }[];
    reviewer: string | null;
    created_at: string | null;
};

defineProps<{
    records: Paginated<OutsideWorkRow>;
    filters: HistoryFilters;
    reviewCount: number | null;
    workplaces: { id: number; name: string }[];
}>();

function workDates(record: OutsideWorkRow) {
    const start = formatShortDate(record.work_date);
    return record.work_end_date && record.work_end_date !== record.work_date
        ? start + ' – ' + formatShortDate(record.work_end_date)
        : start;
}

const auth = usePage().props.auth;
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4 p-4 md:p-6">
        <Head title="Official Business" />
        <h1 class="text-xl font-semibold tracking-tight">
            Official Business submissions
        </h1>
        <RequestTable
            :url="index.url()"
            :filters="filters"
            :pagination="records"
            :review-count="reviewCount"
            :workplaces="workplaces"
        >
            <tr v-for="record in records.data" :key="record.id">
                <th scope="row" class="font-normal">
                    <EmployeeIdentity
                        show-initials
                        :name="record.employee"
                        :office="record.assigned_office"
                        :code="record.employee_code"
                    />
                </th>
                <td>
                    {{ workDates(record) }}
                    <span class="block text-xs text-muted-foreground"
                        >{{ record.period }}<br />Filed
                        {{ formatShortDate(record.created_at) }}</span
                    >
                </td>
                <td>
                    <p class="font-semibold">{{ record.activity_name }}</p>
                    <p
                        v-if="record.location"
                        class="text-xs text-muted-foreground"
                    >
                        {{ record.location }}
                    </p>
                </td>
                <td>
                    <RequestStatusBadge :status="record.status" />
                    <span
                        v-if="record.review_stage"
                        class="mt-1 block text-xs text-muted-foreground"
                        >{{ record.review_stage }}</span
                    >
                </td>
                <td>
                    <RequestReviewDialog
                        :request="record"
                        title="Official Business"
                        :employee="record.employee"
                        :code="record.employee_code"
                        :office="record.assigned_office"
                        :work-date="workDates(record)"
                        :url="review.url(record.id)"
                        :approve-label="
                            auth.isClusterHead
                                ? 'Accept and send to HR'
                                : auth.isOfficeAdmin
                                  ? 'Endorse'
                                  : 'Approve'
                        "
                    >
                        <template #status
                            ><RequestStatusBadge :status="record.status"
                        /></template>
                        <section class="rounded-lg border">
                            <div class="border-b bg-muted/50 px-4 py-3">
                                <h3 class="text-base font-semibold">
                                    {{ record.activity_name }}
                                </h3>
                                <p
                                    v-if="record.location"
                                    class="text-muted-foreground"
                                >
                                    {{ record.location }}
                                </p>
                            </div>
                            <dl
                                class="flex flex-wrap justify-between gap-3 px-4 py-3"
                            >
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Work dates
                                    </dt>
                                    <dd class="mt-1 font-medium tabular-nums">
                                        {{ workDates(record) }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Period
                                    </dt>
                                    <dd class="mt-1 font-medium">
                                        {{ record.period }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                        <section>
                            <h3 class="mb-1 font-semibold">
                                Employee’s reason
                            </h3>
                            <p class="whitespace-pre-wrap">
                                {{ record.reason || 'No reason recorded.' }}
                            </p>
                        </section>
                        <section
                            v-if="
                                record.attachments.length || record.can_review
                            "
                        >
                            <h3 class="mb-2 font-semibold">Supporting files</h3>
                            <ul
                                v-if="record.attachments.length"
                                class="divide-y rounded-lg border"
                            >
                                <li
                                    v-for="file in record.attachments"
                                    :key="file.id"
                                >
                                    <a
                                        class="flex min-h-11 items-center gap-3 rounded-lg px-3 py-2 hover:bg-secondary"
                                        :href="
                                            download.url({
                                                outsideWork: record.id,
                                                attachment: file.id,
                                            })
                                        "
                                    >
                                        <Download
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span
                                            class="min-w-0 flex-1 underline underline-offset-4"
                                            >{{ file.name }}</span
                                        >
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{
                                                Math.ceil(file.size / 1024)
                                            }}
                                            KB</span
                                        >
                                    </a>
                                </li>
                            </ul>
                            <p v-else class="text-muted-foreground">
                                No files attached.
                            </p>
                        </section>
                        <p
                            v-if="record.can_review && auth.isClusterHead"
                            class="rounded-lg bg-muted p-3"
                        >
                            HR gives final approval before this activity appears
                            in the DTR.
                        </p>
                    </RequestReviewDialog>
                </td>
            </tr>
        </RequestTable>
    </div>
</template>
