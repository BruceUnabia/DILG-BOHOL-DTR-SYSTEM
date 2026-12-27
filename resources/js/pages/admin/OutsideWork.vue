<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
    returned: boolean;
    can_review: boolean;
    awaiting_hr: boolean;
    can_return: boolean;
    review_notes: string | null;
    attachments: { id: number; name: string; size: number }[];
    reviewer: string | null;
    created_at: string | null;
};

const props = defineProps<{
    records: Paginated<OutsideWorkRow>;
    filters: { status?: OfficialBusinessStatus; review: boolean };
}>();

const status = ref(props.filters.status ?? '');
const reviewOnly = ref(props.filters.review);
const expanded = ref<number | null>(null);
const notes = reactive<Record<number, string>>({});

watch([status, reviewOnly], ([value, onlyMine]) => {
    router.get(
        index.url(),
        value
            ? {
                  status: value,
                  review: value === 'awaiting' && onlyMine ? 1 : undefined,
              }
            : {},
        {
            preserveState: true,
            replace: true,
        },
    );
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
    <div class="flex min-w-0 flex-col gap-4 p-4 md:p-6">
        <Head title="Official Business" />
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Official Business submissions
                </h1>
                <p class="text-sm text-muted-foreground">
                    Official work done away from the workplace.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <label
                    v-if="
                        status === 'awaiting' &&
                        (auth.isHumanResources ||
                            auth.isClusterHead ||
                            auth.isOfficeAdmin)
                    "
                    class="flex min-h-11 items-center gap-2 text-sm"
                >
                    <input
                        v-model="reviewOnly"
                        type="checkbox"
                        class="size-4 accent-primary"
                    />
                    Needs my review
                </label>
                <select
                    v-model="status"
                    class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    aria-label="Status"
                >
                    <option value="">All statuses</option>
                    <option value="awaiting">Awaiting</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
        </div>

        <div
            class="max-w-full overflow-x-auto rounded-xl border bg-card"
            role="region"
            aria-label="Official Business submissions"
            tabindex="0"
        >
            <table
                class="w-full text-left text-sm max-lg:block lg:min-w-[46rem] lg:table-fixed"
            >
                <caption class="sr-only">
                    Official Business submissions and review details
                </caption>
                <thead
                    class="border-b bg-muted/60 text-xs text-muted-foreground max-lg:sr-only"
                >
                    <tr>
                        <th
                            v-for="heading in [
                                'Activity/Location',
                                'Employee',
                                'Work date',
                                'Status',
                                'Details',
                            ]"
                            :key="heading"
                            scope="col"
                            class="px-4 py-3 font-semibold last:w-24"
                        >
                            {{ heading }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y max-lg:block">
                    <tr v-if="!records.data.length">
                        <td
                            colspan="5"
                            class="p-8 text-center text-muted-foreground"
                        >
                            {{
                                reviewOnly && status === 'awaiting'
                                    ? 'No Official Business requests need your review.'
                                    : status
                                      ? 'No submissions match this status.'
                                      : 'No submissions.'
                            }}
                        </td>
                    </tr>
                    <template v-for="record in records.data" :key="record.id">
                        <tr
                            class="max-lg:grid max-lg:grid-cols-[minmax(0,1fr)_auto] max-lg:items-center max-lg:gap-2 max-lg:p-4 max-lg:[&>*]:p-0"
                            :class="
                                expanded === record.id
                                    ? 'bg-secondary'
                                    : 'hover:bg-secondary/50'
                            "
                        >
                            <th
                                scope="row"
                                class="px-4 py-3 font-medium wrap-anywhere max-lg:col-span-2 lg:max-w-xs"
                            >
                                {{ record.activity_name }}
                                <span
                                    v-if="record.location"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ record.location }}</span
                                >
                            </th>
                            <td class="px-4 py-3 wrap-anywhere">
                                <EmployeeIdentity
                                    :name="record.employee"
                                    :office="record.assigned_office"
                                />
                            </td>
                            <td
                                class="px-4 py-3 max-lg:col-start-1 max-lg:row-start-3 max-lg:text-muted-foreground"
                            >
                                {{ formatShortDate(record.work_date) }}
                                <template
                                    v-if="
                                        record.work_end_date &&
                                        record.work_end_date !==
                                            record.work_date
                                    "
                                >
                                    –
                                    {{
                                        formatShortDate(record.work_end_date)
                                    }}</template
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ record.period }}</span
                                >
                            </td>
                            <td
                                class="px-4 py-3 max-lg:col-start-2 max-lg:row-start-2 max-lg:justify-self-end"
                            >
                                <RequestStatusBadge :status="record.status" />
                                <span
                                    v-if="record.awaiting_hr"
                                    class="mt-1 block text-xs text-muted-foreground"
                                    >HR final approval</span
                                >
                            </td>
                            <td class="px-4 py-3 max-lg:justify-self-end">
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
                            class="max-lg:block"
                            :id="'details-' + record.id"
                        >
                            <td
                                colspan="5"
                                class="bg-card px-4 py-4 wrap-anywhere max-lg:block"
                            >
                                <dl
                                    class="grid gap-x-5 gap-y-2 text-sm sm:grid-cols-[auto_1fr]"
                                >
                                    <template v-if="record.reason">
                                        <dt class="text-muted-foreground">
                                            Reason
                                        </dt>
                                        <dd>{{ record.reason }}</dd>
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
                                            (record.returned ||
                                                record.status !== 'awaiting')
                                        "
                                    >
                                        <dt class="text-muted-foreground">
                                            {{
                                                record.returned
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
                                    v-if="record.can_review"
                                    class="mt-3 flex flex-wrap gap-2"
                                >
                                    <Input
                                        v-model="notes[record.id]"
                                        :placeholder="
                                            record.can_return
                                                ? 'Reason (required to return)'
                                                : 'Note (optional)'
                                        "
                                        class="max-w-sm"
                                    />
                                    <Button
                                        size="sm"
                                        @click="decide(record, 'approve')"
                                        >{{
                                            auth.isClusterHead
                                                ? 'Accept and send to HR'
                                                : auth.isOfficeAdmin
                                                  ? 'Endorse'
                                                  : 'Approve'
                                        }}</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="text-red-700 dark:text-red-300"
                                        @click="decide(record, 'reject')"
                                        >Reject</Button
                                    >
                                    <Button
                                        v-if="record.can_return"
                                        size="sm"
                                        variant="outline"
                                        :disabled="!notes[record.id]?.trim()"
                                        @click="decide(record, 'return')"
                                        >Return</Button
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
