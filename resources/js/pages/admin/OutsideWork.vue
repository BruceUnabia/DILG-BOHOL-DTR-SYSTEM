<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatShortDate } from '@/lib/dtr';
import { index, review } from '@/routes/admin/outside-work';
import { download } from '@/routes/admin/outside-work/attachments';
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
    attachments: { id: number; name: string; size: number }[];
    reviewer: string | null;
    created_at: string | null;
};

const props = defineProps<{
    records: Paginated<OutsideWorkRow>;
    filters: { status?: string };
}>();

const status = ref(props.filters.status ?? '');
const expanded = ref<number | null>(null);
const notes = reactive<Record<number, string>>({});

watch(status, (value) => {
    router.get(index.url(), value ? { status: value } : {}, {
        preserveState: true,
        replace: true,
    });
});

function decide(
    record: OutsideWorkRow,
    decision: 'approve' | 'reject' | 'return',
): void {
    router.post(
        review.url(record.id),
        { decision, notes: notes[record.id] || null },
        { preserveScroll: true },
    );
}
const auth = usePage().props.auth;
</script>

<template>
    <Head title="Official Business" />

    <div class="flex min-w-0 flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Official Business submissions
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
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="endorsed">Awaiting HR</option>
                <option value="returned">Returned to Admin</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
            </select>
        </div>

        <div
            class="max-w-full overflow-x-auto rounded-xl border bg-card"
            role="region"
            aria-label="Official Business submissions"
            tabindex="0"
        >
            <table class="w-full min-w-[46rem] text-left text-sm">
                <caption class="sr-only">
                    Official Business submissions and review details
                </caption>
                <thead class="bg-muted/50 text-xs text-muted-foreground">
                    <tr>
                        <th
                            v-for="heading in [
                                'Activity',
                                'Employee',
                                'Work date',
                                'Location',
                                'Status',
                                'Details',
                            ]"
                            :key="heading"
                            scope="col"
                            class="px-4 py-3 font-medium"
                        >
                            {{ heading }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="!records.data.length">
                        <td
                            colspan="6"
                            class="p-8 text-center text-muted-foreground"
                        >
                            {{
                                status
                                    ? 'No submissions match this status.'
                                    : 'No submissions.'
                            }}
                        </td>
                    </tr>
                    <template v-for="record in records.data" :key="record.id">
                        <tr class="hover:bg-muted/30">
                            <th
                                scope="row"
                                class="max-w-xs px-4 py-3 font-medium break-words"
                            >
                                {{ record.activity_name }}
                            </th>
                            <td class="px-4 py-3">{{ record.employee }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ formatShortDate(record.work_date)
                                }}<span
                                    class="block text-xs text-muted-foreground"
                                    >{{ record.period }}</span
                                >
                            </td>
                            <td class="max-w-xs px-4 py-3 break-words">
                                {{ record.location }}
                            </td>
                            <td class="px-4 py-3">
                                <RequestStatusBadge :status="record.status" />
                            </td>
                            <td class="px-4 py-3">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :aria-expanded="expanded === record.id"
                                    :aria-controls="'details-' + record.id"
                                    @click="
                                        expanded =
                                            expanded === record.id
                                                ? null
                                                : record.id
                                    "
                                    >{{
                                        expanded === record.id
                                            ? 'Hide'
                                            : 'View'
                                    }}<span class="sr-only">
                                        details for
                                        {{ record.activity_name }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                        <tr
                            v-show="expanded === record.id"
                            :id="'details-' + record.id"
                        >
                            <td colspan="6" class="bg-muted/20 px-4 py-4">
                                <dl
                                    class="grid gap-x-5 gap-y-2 text-sm sm:grid-cols-[auto_1fr]"
                                >
                                    <dt class="text-muted-foreground">
                                        Reason
                                    </dt>
                                    <dd>{{ record.reason }}</dd>
                                    <template v-if="record.remarks">
                                        <dt class="text-muted-foreground">
                                            Remarks
                                        </dt>
                                        <dd>{{ record.remarks }}</dd>
                                    </template>
                                    <dt class="text-muted-foreground">
                                        Submitted
                                    </dt>
                                    <dd>
                                        {{ formatDateTime(record.created_at) }}
                                    </dd>
                                    <template v-if="record.endorser">
                                        <dt class="text-muted-foreground">
                                            Endorsed by
                                        </dt>
                                        <dd>
                                            {{ record.endorser }} ·
                                            {{
                                                formatDateTime(
                                                    record.endorsed_at,
                                                )
                                            }}
                                            <span
                                                v-if="record.endorsement_notes"
                                            >
                                                ·
                                                {{
                                                    record.endorsement_notes
                                                }}</span
                                            >
                                        </dd>
                                    </template>
                                    <template
                                        v-if="
                                            record.reviewer &&
                                            [
                                                'returned',
                                                'approved',
                                                'rejected',
                                            ].includes(record.status)
                                        "
                                    >
                                        <dt class="text-muted-foreground">
                                            {{
                                                record.status === 'returned'
                                                    ? 'Returned by'
                                                    : 'Reviewed by'
                                            }}
                                        </dt>
                                        <dd>
                                            {{ record.reviewer }}
                                            <span v-if="record.review_notes"
                                                >—
                                                {{ record.review_notes }}</span
                                            >
                                        </dd>
                                    </template>
                                </dl>
                                <div
                                    v-if="record.attachments.length"
                                    class="mt-3 space-y-1 text-sm"
                                >
                                    <p class="font-medium">Supporting files</p>
                                    <ul class="flex flex-wrap gap-x-3 gap-y-1">
                                        <li
                                            v-for="file in record.attachments"
                                            :key="file.id"
                                        >
                                            <a
                                                class="break-all text-primary underline"
                                                :href="
                                                    download.url({
                                                        outsideWork: record.id,
                                                        attachment: file.id,
                                                    })
                                                "
                                                >{{ file.name }}</a
                                            >
                                        </li>
                                    </ul>
                                </div>
                                <div
                                    v-if="
                                        (auth.isOfficeAdmin &&
                                            ['pending', 'returned'].includes(
                                                record.status,
                                            )) ||
                                        (auth.isHumanResources &&
                                            record.status === 'endorsed')
                                    "
                                    class="mt-3 flex flex-wrap gap-2"
                                >
                                    <Input
                                        v-model="notes[record.id]"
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
                                        @click="decide(record, 'approve')"
                                        >{{
                                            auth.isOfficeAdmin
                                                ? 'Endorse'
                                                : 'Approve'
                                        }}</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        @click="decide(record, 'reject')"
                                        >Reject</Button
                                    >
                                </div>
                            </td>
                        </tr></template
                    >
                </tbody>
            </table>
        </div>

        <PaginationLinks
            :links="records.links"
            :from="records.from"
            :to="records.to"
            :total="records.total"
        />
    </div>
</template>
