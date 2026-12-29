<script setup lang="ts">
import EmployeeRequestHistory from '@/components/dtr/EmployeeRequestHistory.vue';
import type { RequestFilters as HistoryFilters } from '@/types/dtr';
import type { ResourcePage } from '@/types/dtr';

import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';

import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/dtr';
import { index, store } from '@/routes/corrections';
import type { AttendanceSummary, CorrectionRequest } from '@/types/dtr';

const props = defineProps<{
    filters: HistoryFilters;
    requests: ResourcePage<CorrectionRequest>;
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

function reset() {
    type.value = 'missing_time_out';
    recordId.value = '';
    proposed.value = '';
    proposedEnd.value = '';
}
</script>

<template>
    <EmployeeRequestHistory
        title="Attendance corrections"
        :url="index.url()"
        :submit-url="store.url({ mergeQuery: {} })"
        :filters="filters"
        :items="requests.data"
        :pagination="requests.meta"
        corrections
        :prefill="!!selectedRecord"
        @reset="reset"
    >
        <template #form="{ errors }">
            <div class="grid gap-1.5">
                <Label for="type">Request type</Label>
                <select
                    id="type"
                    aria-describedby="type-error"
                    :aria-invalid="!!errors.type"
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
                <InputError id="type-error" :message="errors.type" />
            </div>

            <div v-if="needsRecord" class="grid gap-1.5">
                <Label for="attendance_record_id">Attendance record</Label>
                <select
                    id="attendance_record_id"
                    aria-describedby="attendance_record_id-error"
                    :aria-invalid="!!errors.attendance_record_id"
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
                <InputError
                    id="attendance_record_id-error"
                    :message="errors.attendance_record_id"
                />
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
                    aria-describedby="proposed_time-error"
                    :aria-invalid="!!errors.proposed_time"
                    v-model="proposed"
                    name="proposed_time"
                    type="datetime-local"
                    required
                />
                <InputError
                    id="proposed_time-error"
                    :message="errors.proposed_time"
                />
            </div>

            <div v-if="type === 'missing_time_in'" class="grid gap-1.5">
                <Label for="proposed_end_time"
                    >Actual time-out
                    <span class="text-muted-foreground">(optional)</span></Label
                >
                <Input
                    id="proposed_end_time"
                    aria-describedby="proposed_end_time-error"
                    :aria-invalid="!!errors.proposed_end_time"
                    v-model="proposedEnd"
                    name="proposed_end_time"
                    type="datetime-local"
                />
                <InputError
                    id="proposed_end_time-error"
                    :message="errors.proposed_end_time"
                />
            </div>

            <div class="grid gap-1.5">
                <Label for="reason">Reason</Label>
                <textarea
                    id="reason"
                    aria-describedby="reason-error"
                    :aria-invalid="!!errors.reason"
                    name="reason"
                    required
                    class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                />
                <InputError id="reason-error" :message="errors.reason" />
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
        </template>
        <template #details="{ item: record }">
            <dl
                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 tabular-nums"
            >
                <template v-if="record.attendance_record">
                    <dt class="text-muted-foreground">Record</dt>
                    <dd>{{ record.attendance_record.transaction_number }}</dd>
                    <dt class="text-muted-foreground">
                        Original
                        {{ record.attendance_record.type_label.toLowerCase() }}
                    </dt>
                    <dd>
                        {{
                            formatDateTime(
                                record.original_time ??
                                    record.attendance_record.effective_at,
                            )
                        }}
                    </dd>
                </template>
                <template v-if="record.type === 'duplicate_attendance'">
                    <dt class="text-muted-foreground">Requested change</dt>
                    <dd>Void duplicate attendance</dd>
                </template>
                <template v-else>
                    <dt class="text-muted-foreground">
                        {{
                            record.type === 'missing_time_in'
                                ? 'Requested time-in'
                                : record.type === 'missing_time_out'
                                  ? 'Requested time-out'
                                  : 'Requested time'
                        }}
                    </dt>
                    <dd>{{ formatDateTime(record.proposed_time) }}</dd>
                </template>
                <template v-if="record.proposed_end_time">
                    <dt class="text-muted-foreground">Requested time-out</dt>
                    <dd>{{ formatDateTime(record.proposed_end_time) }}</dd>
                </template>
            </dl>
        </template>
    </EmployeeRequestHistory>
</template>
