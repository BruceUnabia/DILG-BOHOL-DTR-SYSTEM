<script setup lang="ts">
import {
    Form,
    Head,
    Link,
    router,
    useHttp,
    usePage,
    usePoll,
} from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    Camera,
    CheckCircle2,
    KeyRound,
    Loader2,
    QrCode,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import QrScanner from '@/components/dtr/QrScanner.vue';
import InputError from '@/components/InputError.vue';
import ShiftClock from '@/components/dtr/ShiftClock.vue';
import SelfieCamera from '@/components/dtr/SelfieCamera.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    deviceId,
    formatDateTime,
    formatShortDate,
    formatTime,
    getCurrentLocation,
    todayDate,
} from '@/lib/dtr';
import { login } from '@/routes';
import { access, history, requestAccessCode, store } from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';
import type { AttendanceSummary, AttendanceTypeValue } from '@/types/dtr';

type ShiftAttendance = { timeIn: string | null; timeOut: string | null };

type Props = {
    employee: {
        employee_code: string;
        full_name: string;
        position: string | null;
        workplace: string | null;
    };
    openTimeIn: AttendanceSummary | null;
    todayAttendance: { morning: ShiftAttendance; afternoon: ShiftAttendance };
    fieldOfficerAttendance: (ShiftAttendance & { date: string }) | null;
    recent: AttendanceSummary[];
    pendingRequests: { corrections: number; outsideWork: number };
    scannedCode: string | null;
    canRequestCode: boolean;
    isOpd: boolean;
    requiresMissingTimeOutCorrection: boolean;
    awaitingTimeOut: boolean;
    accessRequest: {
        id: number;
        status:
            | 'pending'
            | 'approved'
            | 'rejected'
            | 'used'
            | 'expired'
            | 'revoked';
        created_at: string;
        expires_at: string | null;
        code: string | null;
        reviewer: string | null;
        notes: string | null;
    } | null;
    serverTime: string;
    canSetAttendanceTime: boolean;
    locationRequired: boolean;
};

const props = defineProps<Props>();
const shifts = [
    { key: 'morning', label: 'Morning' },
    { key: 'afternoon', label: 'Afternoon' },
] as const;

type Step =
    | 'scan'
    | 'validating'
    | 'confirm'
    | 'photo'
    | 'submitting'
    | 'done'
    | 'error';

const dialogOpen = ref(false);
const qrScanner = ref<InstanceType<typeof QrScanner> | null>(null);
let flowVersion = 0;
let switching = false;
const requestOpen = ref(false);
const requestStatus = {
    pending: 'Waiting for approval',
    approved: 'One-time code ready',
    rejected: 'Request declined',
    used: 'Code used',
    expired: 'Code expired',
    revoked: 'Code revoked',
};
const awaitingCode = computed(
    () =>
        props.accessRequest?.status === 'pending' ||
        props.accessRequest?.status === 'approved',
);
const { start, stop } = usePoll(
    15000,
    { only: ['accessRequest', 'canRequestCode'] },
    { autoStart: awaitingCode.value },
);
watch(awaitingCode, (awaiting) => {
    if (awaiting) {
        start();
    } else {
        stop();
    }
});
const step = ref<Step>('scan');
const actionType = ref<AttendanceTypeValue>('time_in');
const workplaceName = ref<string | null>(null);
const manualCode = ref('');
const flowError = ref<string | null>(null);
const recorded = ref<AttendanceSummary | null>(null);
type PunchTime = { hour: string; minute: string; period: string };
const manualTime = ref<PunchTime | null>(null);

const accessHttp = useHttp<
    { code: string; scanned: boolean },
    {
        workplace: { id: number; name: string };
    }
>({ code: '', scanned: false });
const attendanceHttp = useHttp<
    {
        type: AttendanceTypeValue;
        attendance_time: string | null;
        latitude: number | null;
        longitude: number | null;
        accuracy: number | null;
        location_error: string | null;
        device_id: string | null;
        photo: File | null;
    },
    { data: AttendanceSummary }
>({
    type: 'time_in',
    attendance_time: null,
    latitude: null,
    longitude: null,
    accuracy: null,
    location_error: null,
    device_id: null,
    photo: null,
});
const page = usePage();
const localClock = useNow({ interval: 1000 });
const clockOffset = ref(0);
watch(
    () => props.serverTime,
    (value) => {
        clockOffset.value = Date.parse(value) - Date.now();
    },
    { immediate: true },
);
const currentTime = computed(
    () => new Date(localClock.value.getTime() + clockOffset.value),
);
const clockFormat = new Intl.DateTimeFormat('en-US', {
    timeZone: page.props.timezone,
    hour12: true,
    hour: 'numeric',
    minute: '2-digit',
});
const liveTime = computed(() =>
    clockFormat.format(currentTime.value).replace(/\s+/g, ' '),
);
const timeFields = [
    {
        key: 'hour',
        label: 'Hour',
        options: Array.from({ length: 12 }, (_, i) => String(i + 1)),
    },
    {
        key: 'minute',
        label: 'Minute',
        options: Array.from({ length: 60 }, (_, i) =>
            String(i).padStart(2, '0'),
        ),
    },
    { key: 'period', label: 'AM or PM', options: ['AM', 'PM'] },
] as const;
const attendanceTime = computed<PunchTime>(() => {
    if (manualTime.value) return manualTime.value;
    const [hour, minute, period] = liveTime.value.split(/[: ]/);
    return { hour, minute, period };
});

function changeTime(field: keyof PunchTime, event: Event): void {
    manualTime.value = {
        ...attendanceTime.value,
        [field]: (event.target as HTMLSelectElement).value,
    };
}
const missedTimeIn = computed(() =>
    props.openTimeIn &&
    props.openTimeIn.effective_at.slice(0, 10) < todayDate(currentTime.value)
        ? props.openTimeIn
        : null,
);
const isTimedIn = computed(
    () => props.openTimeIn !== null && !missedTimeIn.value,
);
const fieldOfficerToday = computed(() =>
    props.fieldOfficerAttendance?.date === todayDate(currentTime.value)
        ? props.fieldOfficerAttendance
        : null,
);
const needsCorrection = computed(
    () =>
        !!missedTimeIn.value &&
        props.requiresMissingTimeOutCorrection &&
        !props.awaitingTimeOut,
);
const wrongPeriod = computed(
    () =>
        props.canSetAttendanceTime &&
        attendanceTime.value.period ===
            (actionType.value === 'time_in' ? 'PM' : 'AM'),
);
const fieldOfficerFinished = computed(() => !!fieldOfficerToday.value?.timeOut);
const hasTimedOutToday = computed(() =>
    props.fieldOfficerAttendance
        ? fieldOfficerFinished.value
        : shifts.some(({ key }) => props.todayAttendance[key].timeOut !== null),
);
const waitingForAfternoon = computed(
    () =>
        props.fieldOfficerAttendance !== null &&
        isTimedIn.value &&
        clockFormat
            .formatToParts(currentTime.value)
            .some((part) => part.type === 'dayPeriod' && part.value === 'AM'),
);
const actionLabel = computed(() =>
    actionType.value === 'time_in' ? 'Time In' : 'Time Out',
);

function requestErrorMessage(exception: unknown): string {
    const status = (exception as { response?: { status?: number } })?.response
        ?.status;

    if (status === 401) {
        window.location.replace(login.url());
        return 'Your session ended. Sign in again to continue.';
    }

    return (
        {
            419: 'Your session expired. Refresh the page and try again.',
            429: 'Too many attempts. Wait a minute and try again.',
            403: 'You are not allowed to do this.',
        }[status ?? 0] ??
        'Could not reach the server. Check your connection and try again.'
    );
}

function openFlow(type: AttendanceTypeValue): void {
    actionType.value = type;
    step.value = 'scan';
    flowError.value = null;
    recorded.value = null;
    manualTime.value = null;
    manualCode.value = '';
    accessHttp.clearErrors();
    attendanceHttp.clearErrors();
    attendanceHttp.photo = null;
    dialogOpen.value = true;
}

function useApprovedCode(): void {
    if (!props.accessRequest?.code || accessHttp.processing) return;
    if (!dialogOpen.value) openFlow(isTimedIn.value ? 'time_out' : 'time_in');
    void redeem(props.accessRequest.code);
}

async function redeem(code: string, scanned = false): Promise<void> {
    if (
        !dialogOpen.value ||
        switching ||
        !code.trim() ||
        accessHttp.processing
    ) {
        return;
    }

    const version = flowVersion;
    if (qrScanner.value) {
        switching = true;
        await qrScanner.value.shutdown();
        switching = false;
        if (version !== flowVersion || !dialogOpen.value) return;
    }
    step.value = 'validating';
    accessHttp.code = code.trim();
    accessHttp.scanned = scanned;

    try {
        const response = await accessHttp.post(access.url());

        if (
            version !== flowVersion ||
            !dialogOpen.value ||
            step.value !== 'validating'
        )
            return;
        if (!response) {
            step.value = 'scan';
            return;
        }

        workplaceName.value = response.workplace.name;
        step.value = 'confirm';
    } catch (exception) {
        if (
            version !== flowVersion ||
            !dialogOpen.value ||
            step.value !== 'validating'
        )
            return;
        step.value = 'scan';
        accessHttp.setError('code', requestErrorMessage(exception));
    }
}

function confirmAttendance(): void {
    flowError.value = null;
    attendanceHttp.attendance_time = null;
    if (props.canSetAttendanceTime && manualTime.value !== null) {
        const { hour, minute, period } = manualTime.value;
        const hour24 = (Number(hour) % 12) + (period === 'PM' ? 12 : 0);
        attendanceHttp.attendance_time =
            String(hour24).padStart(2, '0') + ':' + minute;
    }

    step.value = 'photo';
}

async function recordAttendance(photo: File): Promise<void> {
    step.value = 'submitting';
    const location = await getCurrentLocation();
    if (!location.ok && props.locationRequired) {
        flowError.value = `${location.error}. Try again to record attendance.`;
        step.value = 'confirm';
        return;
    }

    Object.assign(attendanceHttp, {
        type: actionType.value,
        device_id: deviceId(),
        photo,
        ...(location.ok
            ? {
                  latitude: location.latitude,
                  longitude: location.longitude,
                  accuracy: location.accuracy,
                  location_error: null,
              }
            : {
                  latitude: null,
                  longitude: null,
                  accuracy: null,
                  location_error: location.error,
              }),
    });

    try {
        const response = await attendanceHttp.post(store.url());

        if (!response) {
            flowError.value =
                Object.values(attendanceHttp.errors)[0] ??
                'Attendance was not recorded.';
            step.value = attendanceHttp.errors.attendance_time
                ? 'confirm'
                : attendanceHttp.errors.photo
                  ? 'photo'
                  : 'error';

            return;
        }

        recorded.value = response.data;
        step.value = 'done';
    } catch (exception) {
        flowError.value = requestErrorMessage(exception);
        step.value = 'error';
    } finally {
        attendanceHttp.photo = null;
    }
}

async function closeFlow(): Promise<void> {
    flowVersion++;
    if (qrScanner.value) await qrScanner.value.shutdown();
    dialogOpen.value = false;
}

watch(dialogOpen, (open) => {
    if (!open && step.value !== 'scan') {
        attendanceHttp.photo = null;
        router.reload({
            only: [
                'openTimeIn',
                'awaitingTimeOut',
                'canRequestCode',
                'todayAttendance',
                'fieldOfficerAttendance',
                'recent',
                'serverTime',
                'accessRequest',
            ],
        });
    }
});

onMounted(() => {
    if (
        props.scannedCode &&
        !needsCorrection.value &&
        !fieldOfficerFinished.value &&
        !waitingForAfternoon.value
    ) {
        openFlow(isTimedIn.value ? 'time_out' : 'time_in');
        void redeem(props.scannedCode, true);
    }
});
</script>

<template>
    <div
        class="grid items-start gap-4 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)] lg:gap-6"
    >
        <Head title="Attendance" />
        <div class="grid min-w-0 gap-3 lg:gap-4">
            <section
                class="dilg-brand-panel rounded-xl p-4 sm:p-5 lg:p-6"
                aria-label="Current attendance"
            >
                <ShiftClock :server-time="serverTime">
                    <h1
                        class="my-1 text-2xl leading-tight font-bold sm:text-3xl"
                    >
                        {{
                            needsCorrection
                                ? 'Missing time-out'
                                : isTimedIn
                                  ? 'On duty'
                                  : hasTimedOutToday
                                    ? 'Timed out'
                                    : 'Off duty'
                        }}
                    </h1>
                    <p class="text-sm wrap-anywhere">
                        {{ employee.workplace || 'No assigned workplace' }}
                    </p>
                </ShiftClock>
                <template v-if="fieldOfficerAttendance">
                    <dl
                        class="mt-4 grid grid-cols-2 gap-4 border-t border-white/30 pt-3"
                    >
                        <div>
                            <dt class="text-xs text-white/85">
                                Morning Time In
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ formatTime(fieldOfficerToday?.timeIn) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-white/85">
                                Afternoon Time Out
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ formatTime(fieldOfficerToday?.timeOut) }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-3 text-xs text-white/85">
                        The DTR accounts for lunch from 12:00 PM to 1:00 PM.
                    </p>
                </template>
                <table
                    v-else
                    class="mt-4 w-full table-fixed border-t border-white/30 text-left"
                >
                    <caption class="sr-only">
                        Today's attendance by shift
                    </caption>
                    <thead class="text-xs text-white/85">
                        <tr>
                            <th scope="col" class="w-[30%]">
                                <span class="sr-only">Shift</span>
                            </th>
                            <th
                                scope="col"
                                class="px-2 pt-2.5 pb-2 font-medium"
                            >
                                Time In
                            </th>
                            <th
                                scope="col"
                                class="px-2 pt-2.5 pb-2 font-medium"
                            >
                                Time Out
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        class="divide-y divide-white/15 border-t border-white/15"
                    >
                        <tr v-for="{ key, label } in shifts" :key="key">
                            <th
                                scope="row"
                                class="py-1.5 text-xs font-medium text-white/90"
                            >
                                {{ label }}
                            </th>
                            <td
                                class="px-2 py-1.5 text-sm font-semibold whitespace-nowrap tabular-nums sm:text-base"
                            >
                                {{ todayAttendance[key].timeIn ?? '—' }}
                            </td>
                            <td
                                class="px-2 py-1.5 text-sm font-semibold whitespace-nowrap tabular-nums sm:text-base"
                            >
                                {{ todayAttendance[key].timeOut ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <div v-if="missedTimeIn" class="grid gap-2">
                <p class="text-sm text-muted-foreground">
                    Missing time-out for
                    {{ formatShortDate(missedTimeIn.effective_at) }}. This shift
                    will count toward your DTR after
                    {{ fieldOfficerAttendance ? 'Cluster Head' : 'HR' }}
                    approval.
                    <span v-if="awaitingTimeOut">
                        Your correction is under review.
                        <template v-if="!fieldOfficerFinished"
                            >You can time in without waiting for
                            approval.</template
                        >
                    </span>
                    <span v-else-if="needsCorrection"
                        >Submit a correction to time in today.</span
                    >
                </p>
                <Button
                    v-if="!awaitingTimeOut"
                    as-child
                    class="h-12 w-full rounded-lg text-base font-semibold"
                >
                    <Link
                        :href="
                            corrections({
                                query: {
                                    record: missedTimeIn.id,
                                    type: 'missing_time_out',
                                },
                            })
                        "
                        >Request missing time-out
                        <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
            </div>
            <p
                v-if="fieldOfficerFinished"
                role="status"
                class="text-sm text-muted-foreground"
            >
                Your attendance is complete for today.
            </p>
            <p
                v-else-if="waitingForAfternoon"
                role="status"
                class="text-sm text-muted-foreground"
            >
                Time Out is available at 12:00 PM.
            </p>
            <Button
                v-else-if="!needsCorrection"
                :variant="missedTimeIn ? 'outline' : 'default'"
                class="h-12 w-full rounded-lg text-base font-semibold"
                @click="openFlow(isTimedIn ? 'time_out' : 'time_in')"
            >
                {{ isTimedIn ? 'Time Out' : 'Time In' }}
                <ArrowRight aria-hidden="true" />
            </Button>
            <section
                v-if="!fieldOfficerFinished && !needsCorrection"
                class="grid gap-2 rounded-xl border bg-card p-3 text-sm"
                aria-label="One-time access code"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <KeyRound class="size-5 shrink-0 text-primary" />
                        <div role="status">
                            <h2 class="font-semibold">
                                {{
                                    !canRequestCode
                                        ? 'One-time access code'
                                        : accessRequest
                                          ? requestStatus[accessRequest.status]
                                          : 'Can’t scan the QR code?'
                                }}
                            </h2>
                            <p
                                class="text-xs text-muted-foreground"
                                v-if="!canRequestCode"
                            >
                                Ask HR to assign an active workplace.
                            </p>
                            <p
                                v-else-if="accessRequest?.code"
                                class="text-xs text-muted-foreground"
                            >
                                Expires
                                {{ formatDateTime(accessRequest.expires_at) }}
                            </p>
                            <p
                                v-else-if="accessRequest"
                                class="text-xs text-muted-foreground"
                            >
                                #{{ accessRequest.id }} ·
                                {{ formatDateTime(accessRequest.created_at) }}
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Request one entry from
                                {{
                                    fieldOfficerAttendance
                                        ? 'your Cluster Head'
                                        : isOpd
                                          ? 'HR'
                                          : 'your Cluster Head or HR'
                                }}.
                            </p>
                        </div>
                    </div>
                    <Button
                        v-if="
                            canRequestCode &&
                            !accessRequest?.code &&
                            accessRequest?.status !== 'pending'
                        "
                        variant="outline"
                        @click="requestOpen = true"
                        >Request code</Button
                    >
                </div>
                <p
                    v-if="accessRequest?.notes"
                    class="wrap-anywhere text-muted-foreground"
                >
                    {{ accessRequest.reviewer }} · {{ accessRequest.notes }}
                </p>
                <div
                    v-if="accessRequest?.code"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted p-2"
                >
                    <span
                        class="font-mono text-lg font-semibold tracking-widest select-all"
                        >{{ accessRequest.code }}</span
                    >
                    <Button
                        v-if="!fieldOfficerFinished && !waitingForAfternoon"
                        :disabled="accessHttp.processing"
                        @click="useApprovedCode"
                        >Use for
                        {{ isTimedIn ? 'time-out' : 'time-in' }}</Button
                    >
                </div>
            </section>
            <Dialog v-model:open="requestOpen">
                <DialogContent class="max-h-[90dvh] overflow-auto">
                    <DialogHeader>
                        <DialogTitle>Request an access code</DialogTitle>
                        <DialogDescription
                            >{{
                                fieldOfficerAttendance
                                    ? 'Your Cluster Head'
                                    : isOpd
                                      ? 'HR'
                                      : 'Your Cluster Head or HR'
                            }}
                            can approve one time-in or time-out at
                            {{ employee.workplace }}. The code will appear on
                            this page.</DialogDescription
                        >
                    </DialogHeader>
                    <Form
                        v-bind="requestAccessCode.form()"
                        class="grid gap-4"
                        preserve-scroll
                        @success="requestOpen = false"
                        #default="{ errors, processing }"
                    >
                        <label class="grid gap-1.5 text-sm font-medium"
                            >Why can’t you scan?
                            <textarea
                                name="reason"
                                class="rounded-md border p-2 font-normal"
                                rows="3"
                                maxlength="500"
                                required
                                placeholder="For example, the posted QR code is damaged."
                            ></textarea>
                        </label>
                        <InputError :message="errors.reason" />
                        <Button type="submit" :disabled="processing">{{
                            processing ? 'Sending…' : 'Send request'
                        }}</Button>
                    </Form>
                </DialogContent>
            </Dialog>
            <div class="grid grid-cols-2 gap-2">
                <Button
                    variant="secondary"
                    class="h-auto min-h-11 rounded-lg px-1 text-xs whitespace-normal sm:text-sm"
                    as-child
                >
                    <Link :href="outsideWork()"
                        >Official Business ·
                        {{ pendingRequests.outsideWork }}</Link
                    >
                </Button>
                <Button
                    variant="secondary"
                    class="h-auto min-h-11 rounded-lg px-1 text-xs whitespace-normal sm:text-sm"
                    as-child
                >
                    <Link :href="corrections()"
                        >Corrections · {{ pendingRequests.corrections }}</Link
                    >
                </Button>
            </div>
        </div>
        <section
            class="min-w-0 lg:rounded-xl lg:border lg:bg-card lg:px-5 lg:py-2"
        >
            <div class="flex items-center justify-between lg:border-b lg:pb-2">
                <h2 class="text-base font-semibold">Recent activity</h2>
                <Link
                    :href="history()"
                    class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary"
                    >History <ArrowRight class="size-4" aria-hidden="true"
                /></Link>
            </div>
            <p v-if="!recent.length" class="py-5 text-sm text-muted-foreground">
                No attendance yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="record in recent"
                    :key="record.id"
                    class="flex items-center justify-between gap-3 py-3 lg:py-4"
                >
                    <div class="min-w-0">
                        <p class="text-sm font-semibold">
                            {{ record.type_label }}
                            <span
                                v-if="record.voided_at"
                                class="text-xs text-destructive"
                                >VOIDED</span
                            >
                        </p>
                        <p
                            class="mt-0.5 text-xs wrap-anywhere text-muted-foreground"
                        >
                            {{ formatShortDate(record.effective_at)
                            }}<span v-if="record.workplace">
                                · {{ record.workplace.name }}</span
                            >
                        </p>
                    </div>
                    <time
                        :datetime="record.effective_at"
                        class="shrink-0 text-sm font-semibold tabular-nums"
                        >{{ formatTime(record.effective_at) }}</time
                    >
                </li>
            </ul>
        </section>
        <!-- Attendance flow -->
        <Dialog
            :open="dialogOpen"
            @update:open="
                (open) => {
                    if (!open) closeFlow();
                }
            "
        >
            <DialogContent
                class="max-h-[92svh] overflow-y-auto sm:max-w-md"
                :show-close-button="step !== 'submitting'"
                @interact-outside="(event: Event) => event.preventDefault()"
                @escape-key-down="
                    (event: Event) => {
                        if (step === 'submitting') event.preventDefault();
                    }
                "
            >
                <DialogHeader>
                    <DialogTitle>{{ actionLabel }}</DialogTitle>
                    <DialogDescription>
                        <template v-if="step === 'scan'"
                            >Scan the workplace QR code to continue.</template
                        >
                        <template
                            v-else-if="
                                step === 'confirm' || step === 'submitting'
                            "
                        >
                            Code accepted for
                            <strong>{{ workplaceName }}</strong
                            >.
                        </template>
                    </DialogDescription>
                </DialogHeader>

                <!-- 1. Scan -->
                <p v-if="step === 'validating'" role="status">
                    Checking your code...
                </p>
                <div
                    v-else-if="dialogOpen && step === 'scan'"
                    class="space-y-4"
                >
                    <QrScanner
                        ref="qrScanner"
                        @decoded="(code) => redeem(code, true)"
                    />

                    <form
                        class="space-y-2"
                        @submit.prevent="redeem(manualCode)"
                    >
                        <Label for="manual-code"
                            >Your one-time access code</Label
                        >
                        <div class="flex gap-2">
                            <Input
                                id="manual-code"
                                v-model="manualCode"
                                autocomplete="off"
                                autocapitalize="characters"
                                placeholder="e.g. K7MPQ2RX"
                                class="h-11 font-mono tracking-widest uppercase"
                            />
                            <Button
                                type="submit"
                                class="h-11"
                                :disabled="accessHttp.processing || !manualCode"
                            >
                                <QrCode /> Use
                            </Button>
                        </div>
                    </form>
                    <Button
                        v-if="accessRequest?.code"
                        variant="secondary"
                        class="w-full"
                        :disabled="accessHttp.processing"
                        @click="useApprovedCode"
                        >Use approved code</Button
                    >
                    <p
                        v-else-if="accessRequest?.status === 'pending'"
                        role="status"
                        class="text-sm text-muted-foreground"
                    >
                        Request #{{ accessRequest.id }} is waiting for approval.
                    </p>
                    <Button
                        v-else-if="canRequestCode"
                        variant="outline"
                        class="w-full"
                        :disabled="accessHttp.processing"
                        @click="
                            closeFlow();
                            requestOpen = true;
                        "
                        ><KeyRound /> Request a code</Button
                    >
                    <p
                        v-if="accessHttp.errors.code"
                        class="flex gap-2 rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300"
                    >
                        <AlertTriangle class="size-4 shrink-0" />
                        {{ accessHttp.errors.code }}
                    </p>
                </div>

                <form
                    v-else-if="step === 'confirm'"
                    class="space-y-4"
                    @submit.prevent="confirmAttendance"
                >
                    <div v-if="canSetAttendanceTime" class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <Label for="attendance-hour">{{
                                actionLabel
                            }}</Label>
                            <Button
                                v-if="manualTime !== null"
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="manualTime = null"
                            >
                                Use current time
                            </Button>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <select
                                v-for="field in timeFields"
                                :id="'attendance-' + field.key"
                                :key="field.key"
                                :aria-label="field.label"
                                :value="attendanceTime[field.key]"
                                class="h-11 min-w-0 rounded-md border border-input bg-background px-2 text-base tabular-nums shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                                @change="changeTime(field.key, $event)"
                            >
                                <option
                                    v-for="option in field.options"
                                    :key="option"
                                    :value="option"
                                >
                                    {{ option }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <p v-else class="text-2xl font-semibold tabular-nums">
                        {{ liveTime }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        Your location is saved with this attendance entry.
                    </p>
                    <p
                        v-if="wrongPeriod"
                        role="alert"
                        class="text-sm text-amber-800 dark:text-amber-300"
                    >
                        You selected {{ attendanceTime.hour }}:{{
                            attendanceTime.minute
                        }}
                        {{ attendanceTime.period }}.
                        {{
                            actionType === 'time_in'
                                ? 'Select AM for a morning time-in.'
                                : 'Select PM for an afternoon time-out.'
                        }}
                    </p>
                    <p
                        v-if="flowError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ flowError }}
                    </p>
                    <Button
                        type="submit"
                        :disabled="wrongPeriod"
                        class="h-12 w-full text-base"
                    >
                        Continue to photo
                    </Button>
                </form>

                <div v-else-if="step === 'photo'" class="space-y-3">
                    <p class="text-sm text-muted-foreground">
                        Take one photo to attach to this attendance entry.
                    </p>
                    <p
                        v-if="flowError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ flowError }}
                    </p>
                    <SelfieCamera
                        :busy="attendanceHttp.processing"
                        @captured="recordAttendance"
                    />
                </div>

                <!-- 3. Working -->
                <div
                    v-else-if="step === 'submitting'"
                    class="grid place-items-center gap-3 py-10"
                >
                    <Loader2 class="size-10 animate-spin text-primary" />
                    <p role="status" class="text-sm text-muted-foreground">
                        Recording attendance…
                    </p>
                </div>

                <!-- 4. Confirmation -->
                <div v-else-if="step === 'done' && recorded" class="space-y-4">
                    <div
                        class="flex flex-col items-center gap-2 py-2 text-center"
                    >
                        <CheckCircle2 class="size-12 text-emerald-600" />
                        <p class="text-lg font-semibold">
                            {{ recorded.type_label }} recorded
                        </p>
                        <p class="text-3xl font-bold tabular-nums">
                            {{ formatTime(recorded.effective_at) }}
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 rounded-lg bg-muted/60 p-3 text-sm"
                    >
                        <dt class="text-muted-foreground">Transaction</dt>
                        <dd class="font-mono">
                            {{ recorded.transaction_number }}
                        </dd>
                        <dt class="text-muted-foreground">Workplace</dt>
                        <dd>{{ recorded.workplace?.name }}</dd>
                    </dl>
                    <Button class="h-12 w-full" @click="closeFlow">Done</Button>
                </div>

                <!-- Error -->
                <div v-else-if="step === 'error'" class="space-y-4">
                    <p
                        class="flex gap-2 rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300"
                    >
                        <AlertTriangle class="size-4 shrink-0" />
                        {{ flowError }}
                    </p>
                    <Button
                        variant="outline"
                        class="h-12 w-full"
                        @click="closeFlow"
                        >Close</Button
                    >
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
