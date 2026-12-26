<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/dtr';
import { store } from '@/routes/corrections';
import type { AttendanceSummary, CorrectionRequest } from '@/types/dtr';

const props = defineProps<{
    requests: { data: CorrectionRequest[] };
    isFieldOfficer: boolean;
    records: { data: AttendanceSummary[] };
    selectedRecordId: number | null;
    prefillMissingTimeOut: boolean;
}>();

const types = [
    {
        value: 'missing_time_out',
        label: 'Missing time-out',
        hint: 'You timed in but forgot to time out.',
    },
    {
        value: 'missing_time_in',
        label: 'Missing time-in',
        hint: 'You were at work but no time-in was recorded.',
    },
    {
        value: 'incorrect_attendance',
        label: 'Incorrect attendance',
        hint: 'A recorded time is wrong.',
    },
    {
        value: 'duplicate_attendance',
        label: 'Duplicate attendance',
        hint: 'A record should be voided.',
    },
];

const selectedRecord = props.records.data.find(
    (record) => record.id === props.selectedRecordId,
);
const type = ref(
    selectedRecord &&
        !(props.prefillMissingTimeOut && selectedRecord.missing_time_out)
        ? 'incorrect_attendance'
        : 'missing_time_out',
);
const recordId = ref(selectedRecord ? String(selectedRecord.id) : '');

const proposed = ref('');
const proposedEnd = ref('');
const periodWarning = computed(() => {
    if (!props.isFieldOfficer || type.value === 'duplicate_attendance')
        return '';
    const punch =
        type.value === 'incorrect_attendance'
            ? props.records.data.find(
                  (record) => String(record.id) === recordId.value,
              )?.type
            : type.value === 'missing_time_in'
              ? 'time_in'
              : 'time_out';
    function warning(time: string, arrival: boolean): string {
        if (!time) return '';
        const hour = Number(time.slice(11, 13));
        if (hour >= 12 !== arrival) return '';
        const clock = (hour % 12 || 12) + time.slice(13, 16);
        return arrival
            ? 'Time-in is set to ' +
                  clock +
                  ' PM. Did you mean ' +
                  clock +
                  ' AM?'
            : 'Time-out is set to ' +
                  clock +
                  ' AM. Did you mean ' +
                  clock +
                  ' PM?';
    }
    return [
        punch && warning(proposed.value, punch === 'time_in'),
        type.value === 'missing_time_in' && warning(proposedEnd.value, false),
    ]
        .filter(Boolean)
        .join(' ');
});

const needsRecord = computed(() => type.value !== 'missing_time_in');
const needsTime = computed(() => type.value !== 'duplicate_attendance');

/** Only open time-ins can receive a missing time-out. */
const selectableRecords = computed(() =>
    type.value === 'missing_time_out'
        ? props.records.data.filter(
              (record) =>
                  record.type === 'time_in' &&
                  !record.has_time_out &&
                  !['pending', 'endorsed', 'returned'].includes(
                      record.latest_correction_status ?? '',
                  ),
          )
        : props.records.data,
);

const fieldClass =
    'h-11 w-full rounded-md border border-input bg-transparent px-3 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';
</script>

<template>
    <div
        class="grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:gap-6"
    >
        <Head title="Correction requests" />
        <div class="space-y-1 lg:col-span-2">
            <h1 class="text-xl font-semibold tracking-tight lg:text-2xl">
                Attendance corrections
            </h1>
            <p class="text-sm text-muted-foreground">
                Request a change to a time entry. The original record stays in
                your history.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            reset-on-success
            @success="
                proposed = '';
                proposedEnd = '';
                recordId = '';
                type = 'missing_time_out';
            "
            class="min-w-0 space-y-4 rounded-xl border bg-card p-4 sm:p-5 [&_input:not([type=checkbox])]:min-h-11"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-1.5">
                <Label for="type">Request type</Label>
                <select
                    id="type"
                    v-model="type"
                    name="type"
                    :class="fieldClass"
                >
                    <option
                        v-for="option in types"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
                <p class="text-xs text-muted-foreground">
                    {{ types.find((option) => option.value === type)?.hint }}
                </p>
                <InputError :message="errors.type" />
            </div>

            <div v-if="needsRecord" class="grid gap-1.5">
                <Label for="attendance_record_id">Attendance record</Label>
                <select
                    id="attendance_record_id"
                    v-model="recordId"
                    name="attendance_record_id"
                    :class="fieldClass"
                >
                    <option value="" disabled>Select a record</option>
                    <option
                        v-for="record in selectableRecords"
                        :key="record.id"
                        :value="String(record.id)"
                    >
                        {{ record.transaction_number }} ·
                        {{ record.type_label }} ·
                        {{ formatDateTime(record.effective_at) }}
                    </option>
                </select>
                <InputError :message="errors.attendance_record_id" />
            </div>

            <div v-if="needsTime" class="grid gap-1.5">
                <Label for="proposed_time">
                    {{
                        type === 'missing_time_in'
                            ? 'Actual time-in'
                            : type === 'missing_time_out'
                              ? 'Actual time-out'
                              : 'Correct time'
                    }}
                </Label>
                <Input
                    id="proposed_time"
                    v-model="proposed"
                    name="proposed_time"
                    type="datetime-local"
                    required
                />
                <InputError :message="errors.proposed_time" />
            </div>

            <div v-if="type === 'missing_time_in'" class="grid gap-1.5">
                <Label for="proposed_end_time"
                    >Actual time-out
                    <span class="text-muted-foreground">(optional)</span></Label
                >
                <Input
                    id="proposed_end_time"
                    v-model="proposedEnd"
                    name="proposed_end_time"
                    type="datetime-local"
                />
                <InputError :message="errors.proposed_end_time" />
            </div>

            <div class="grid gap-1.5">
                <Label for="reason">Reason</Label>
                <textarea
                    id="reason"
                    name="reason"
                    required
                    class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                />
                <InputError :message="errors.reason" />
            </div>

            <div class="grid gap-1.5">
                <Label for="proposed_details"
                    >Proposed correction details
                    <span class="text-muted-foreground">(optional)</span></Label
                >
                <Input id="proposed_details" name="proposed_details" />
            </div>

            <div
                v-if="periodWarning"
                :key="periodWarning"
                class="grid gap-2 rounded-lg border border-amber-500/50 bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200"
            >
                <p role="alert">{{ periodWarning }}</p>
                <label class="flex items-center gap-2"
                    ><input type="checkbox" required class="size-4" />I checked
                    the AM/PM selection.</label
                >
            </div>
            <Button type="submit" class="h-11 w-full" :disabled="processing"
                >Submit request</Button
            >
        </Form>

        <section class="min-w-0 rounded-xl border bg-card wrap-anywhere">
            <h2
                class="border-b px-4 py-3 text-sm font-semibold sm:px-5 lg:text-base"
            >
                My requests
            </h2>
            <p
                v-if="requests.data.length === 0"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No requests yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="request in requests.data"
                    :key="request.id"
                    class="space-y-1 px-4 py-3 sm:px-5 sm:py-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="font-medium">{{ request.type_label }}</p>
                        <RequestStatusBadge :status="request.status" />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        <template v-if="request.attendance_record"
                            >{{ request.attendance_record.transaction_number }}
                            ·
                        </template>
                        <template v-if="request.proposed_time"
                            >Proposed
                            {{ formatDateTime(request.proposed_time) }} ·
                        </template>
                        Filed {{ formatDateTime(request.created_at) }}
                    </p>
                    <p class="text-sm">{{ request.reason }}</p>
                </li>
            </ul>
        </section>
    </div>
</template>
