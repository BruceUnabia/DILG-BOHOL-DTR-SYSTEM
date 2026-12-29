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
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
    type LocationResult,
    todayDate,
} from '@/lib/dtr';
import { login } from '@/routes';
import {
    access,
    history,
    receipt,
    requestAccessCode,
    store,
} from '@/routes/attendance';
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
    isProgramCoordinator: boolean;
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
    | 'unconfirmed'
    | 'error';

const dialogOpen = ref(false);
const scanAttempt = ref(0);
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
        reference: string;
        workplace: { id: number; name: string };
    }
>({ code: '', scanned: false });
const attendanceHttp = useHttp<
    {
        reference: string;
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
    reference: '',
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

    if (status === 401 || status === 419) {
        window.location.replace(login.url());
        return 'Your session ended. Sign in again to continue.';
    }

    return (
        {
            429: 'Too many attempts. Wait a minute and try again.',
            403: 'You are not allowed to do this.',
        }[status ?? 0] ??
        'Could not reach the server. Check your connection and try again.'
    );
}

const needsAttendanceCheck = ref(false);
const attendanceProps = [
    'openTimeIn',
    'awaitingTimeOut',
    'canRequestCode',
    'todayAttendance',
    'fieldOfficerAttendance',
    'recent',
    'serverTime',
    'accessRequest',
];

const reference = ref('');
const receiptHttp = useHttp<
    Record<string, never>,
    { data: AttendanceSummary | null }
>({});
const checkingAttendance = computed(() => receiptHttp.processing);
const noReceipt = ref(false);
const sessionExpired = ref(false);
const slowUpload = ref(false);
const recoveryKey = 'dtr.pending.' + page.props.auth.user?.id;
let disposed = false;

function rememberSubmission(): void {
    try {
        sessionStorage.setItem(
            recoveryKey,
            JSON.stringify({
                reference: reference.value,
                type: actionType.value,
            }),
        );
    } catch {
        // The live dialog can still verify the receipt when storage is disabled.
    }
}

function clearSubmission(): void {
    needsAttendanceCheck.value = false;
    try {
        sessionStorage.removeItem(recoveryKey);
    } catch {
        // Storage is optional.
    }
}

function restoreSubmission(): boolean {
    try {
        const pending = JSON.parse(
            sessionStorage.getItem(recoveryKey) ?? 'null',
        );
        if (
            !pending ||
            typeof pending.reference !== 'string' ||
            !/^[a-f0-9-]{36}$/i.test(pending.reference) ||
            !['time_in', 'time_out'].includes(pending.type)
        )
            return false;
        reference.value = pending.reference;
        actionType.value = pending.type;
    } catch {
        return false;
    }
    dialogOpen.value = true;
    startRecovery();
    return true;
}

function startRecovery(expired = false): void {
    step.value = 'unconfirmed';
    needsAttendanceCheck.value = true;
    sessionExpired.value = expired;
    noReceipt.value = false;
    if (expired) {
        flowError.value =
            'Your session expired. Sign in again to check this entry before trying again.';
        return;
    }
    void checkAttendance();
}

async function checkAttendance(): Promise<void> {
    if (checkingAttendance.value || disposed) return;
    noReceipt.value = false;
    flowError.value = 'Checking whether this entry was saved...';
    const timer = window.setTimeout(() => receiptHttp.cancel(), 12000);
    try {
        const response = await receiptHttp.get(receipt.url(reference.value));
        if (disposed) return;
        if (response?.data === null) {
            noReceipt.value = true;
            flowError.value =
                'No matching entry yet. It may still be processing. Check again or review History before starting a new scan.';
            return;
        }
        if (
            !response?.data?.transaction_number ||
            response.data.type !== actionType.value
        ) {
            throw new Error('Invalid receipt');
        }
        recorded.value = response.data;
        clearSubmission();
        step.value = 'done';
        if (!dialogOpen.value) router.reload({ only: attendanceProps });
    } catch (error) {
        if (disposed) return;
        const status = (error as { response?: { status?: number } })?.response
            ?.status;
        if (status === 401 || status === 419) {
            startRecovery(true);
        } else {
            flowError.value =
                'Could not verify this entry. Reconnect and check again. Checking will not send another punch.';
        }
    } finally {
        window.clearTimeout(timer);
    }
}

function reviewBeforeRetry(): void {
    clearSubmission();
    window.location.replace(history.url());
}

onBeforeUnmount(() => {
    disposed = true;
    receiptHttp.cancel();
    attendanceHttp.cancel();
    accessHttp.cancel();
});

function openFlow(type: AttendanceTypeValue): void {
    if (needsAttendanceCheck.value) return;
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
    const deadline = window.setTimeout(() => accessHttp.cancel(), 15000);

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
            if (!scanned && props.accessRequest?.code === accessHttp.code) {
                router.reload({ only: ['accessRequest', 'canRequestCode'] });
            }
            return;
        }

        if (!response.reference) {
            step.value = 'scan';
            accessHttp.setError(
                'code',
                'Could not confirm your code. Refresh this page and scan again.',
            );
            return;
        }
        reference.value = response.reference;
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
    } finally {
        window.clearTimeout(deadline);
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

const locating = ref(false);
const reading = ref<LocationResult | null>(null);
let readingTime = 0;

async function locateForPhoto(): Promise<void> {
    if (locating.value) return;
    const version = flowVersion;
    locating.value = true;
    reading.value = null;
    const result = await getCurrentLocation(7_000, 4_000).catch(
        (): LocationResult => ({
            ok: false,
            error: 'Could not access location',
        }),
    );
    if (version !== flowVersion) return;
    locating.value = false;
    reading.value = result;
    readingTime = Date.now();
}

async function recordAttendance(photo: File): Promise<void> {
    if (step.value !== 'photo' || locating.value) return;
    const version = flowVersion;
    if (!reading.value || Date.now() - readingTime > 30_000) {
        await locateForPhoto();
    }
    if (version !== flowVersion || !dialogOpen.value) return;
    const location = reading.value;
    if (!location || (!location.ok && props.locationRequired)) return;
    step.value = 'submitting';

    attendanceHttp.clearErrors();
    Object.assign(attendanceHttp, {
        reference: reference.value,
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

    rememberSubmission();
    slowUpload.value = false;
    const slowTimer = window.setTimeout(() => {
        slowUpload.value = true;
    }, 8000);
    const deadline = window.setTimeout(() => attendanceHttp.cancel(), 45000);
    try {
        const response = await attendanceHttp.post(store.url());
        if (disposed) return;

        if (!response && Object.keys(attendanceHttp.errors).length) {
            clearSubmission();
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

        if (!response?.data?.transaction_number) {
            throw new Error('Unconfirmed attendance');
        }
        clearSubmission();
        recorded.value = response.data;
        step.value = 'done';
    } catch (exception) {
        if (disposed) return;
        const status = (exception as { response?: { status?: number } })
            ?.response?.status;
        if (status === 401 || status === 419) {
            startRecovery(true);
        } else if (status === 403 || status === 429) {
            clearSubmission();
            flowError.value = requestErrorMessage(exception);
            step.value = 'error';
        } else {
            startRecovery();
        }
    } finally {
        window.clearTimeout(slowTimer);
        window.clearTimeout(deadline);
        attendanceHttp.photo = null;
    }
}

function resetLocation(): void {
    flowVersion++;
    locating.value = false;
    reading.value = null;
}

onBeforeUnmount(resetLocation);

async function closeFlow(): Promise<void> {
    resetLocation();
    if (step.value === 'validating') accessHttp.cancel();
    if (qrScanner.value) await qrScanner.value.shutdown();
    dialogOpen.value = false;
}

watch(dialogOpen, (open) => {
    if (!open && step.value !== 'scan' && step.value !== 'unconfirmed') {
        attendanceHttp.photo = null;
        router.reload({ only: attendanceProps });
    }
});

onMounted(() => {
    if (restoreSubmission()) return;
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
            <Button
                v-if="needsAttendanceCheck"
                class="min-h-12"
                @click="dialogOpen = true"
                >Check unconfirmed attendance</Button
            >
            <p
                v-else-if="fieldOfficerFinished"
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
                v-if="
                    !needsAttendanceCheck &&
                    !fieldOfficerFinished &&
                    !needsCorrection
                "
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
                                        : isProgramCoordinator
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
                                    : isProgramCoordinator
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
                    <Link
                        class="flex-col gap-0.5 py-2"
                        :href="
                            outsideWork({
                                query: {
                                    status: pendingRequests.outsideWork
                                        ? 'awaiting'
                                        : undefined,
                                },
                            })
                        "
                        >Official Business
                        <span class="text-muted-foreground">{{
                            pendingRequests.outsideWork
                                ? pendingRequests.outsideWork + ' in progress'
                                : 'View history'
                        }}</span></Link
                    >
                </Button>
                <Button
                    variant="secondary"
                    class="h-auto min-h-11 rounded-lg px-1 text-xs whitespace-normal sm:text-sm"
                    as-child
                >
                    <Link
                        class="flex-col gap-0.5 py-2"
                        :href="
                            corrections({
                                query: {
                                    status: pendingRequests.corrections
                                        ? 'awaiting'
                                        : undefined,
                                },
                            })
                        "
                        >Corrections
                        <span class="text-muted-foreground">{{
                            pendingRequests.corrections
                                ? pendingRequests.corrections + ' in progress'
                                : 'View history'
                        }}</span></Link
                    >
                </Button>
            </div>
        </div>
        <section
            class="min-w-0 lg:rounded-xl lg:border lg:bg-card lg:px-5 lg:py-2"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-x-2 lg:border-b lg:pb-2"
            >
                <h2 id="recent-activity" class="text-lg! font-semibold">
                    Recent activity
                </h2>
                <Link
                    :href="history()"
                    class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary"
                    >View all history
                    <ArrowRight class="size-4" aria-hidden="true"
                /></Link>
            </div>
            <p v-if="!recent.length" class="py-5 text-sm text-muted-foreground">
                No attendance yet.
            </p>
            <ul v-else aria-labelledby="recent-activity">
                <li
                    v-for="(record, index) in recent.slice(0, 6)"
                    :key="record.id"
                    class="flex items-center justify-between gap-3 border-t py-4 first:border-0"
                    :class="{ 'max-lg:hidden': index >= 4 }"
                >
                    <div class="min-w-0">
                        <p class="text-base font-medium">
                            {{ record.type_label }}
                            <span
                                v-if="record.voided_at"
                                class="text-xs text-destructive"
                                >VOIDED</span
                            >
                        </p>
                        <p
                            class="mt-1 text-sm wrap-anywhere text-muted-foreground"
                        >
                            {{ formatShortDate(record.effective_at)
                            }}<span v-if="record.workplace">
                                · {{ record.workplace.name }}</span
                            >
                        </p>
                    </div>
                    <time
                        :datetime="record.effective_at"
                        class="shrink-0 text-base font-semibold tabular-nums"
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
                    <div v-if="accessHttp.errors.code" class="space-y-3">
                        <p
                            role="alert"
                            class="flex gap-2 text-sm text-destructive"
                        >
                            <AlertTriangle class="size-4 shrink-0" />
                            {{ accessHttp.errors.code }}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 w-full"
                            @click="accessHttp.clearErrors()"
                            ><QrCode /> Scan again</Button
                        >
                    </div>
                    <QrScanner
                        v-else
                        :key="scanAttempt"
                        ref="qrScanner"
                        @retry="scanAttempt++"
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
                                :disabled="
                                    accessHttp.processing || !manualCode.trim()
                                "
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
                    <p v-if="locating" role="status" class="text-sm">
                        Finding your location…
                    </p>
                    <div
                        v-else-if="reading && !reading.ok && locationRequired"
                        class="space-y-2"
                    >
                        <p role="alert" class="text-sm text-destructive">
                            {{ reading.error }}. If using Messenger, open the
                            link in Chrome or Safari.
                        </p>
                        <Button
                            class="h-11 w-full"
                            variant="outline"
                            @click="locateForPhoto"
                        >
                            Retry location
                        </Button>
                    </div>
                    <SelfieCamera
                        :locating="locating"
                        :location-missing="locationRequired && !reading?.ok"
                        @ready="locateForPhoto"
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
                        {{
                            slowUpload
                                ? 'Still sending your entry. If the connection drops, we will check whether it was saved.'
                                : 'Recording attendance...'
                        }}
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

                <div v-else-if="step === 'unconfirmed'" class="space-y-3">
                    <p class="font-semibold">
                        Submission could not be confirmed
                    </p>
                    <p role="status" class="text-sm wrap-anywhere">
                        {{ flowError }}
                    </p>
                    <Button v-if="sessionExpired" as-child class="h-12 w-full"
                        ><a :href="login.url()">Sign in again</a></Button
                    >
                    <template v-else>
                        <Button
                            class="h-12 w-full"
                            :disabled="checkingAttendance"
                            @click="checkAttendance"
                        >
                            <Loader2
                                v-if="checkingAttendance"
                                class="animate-spin"
                            />
                            {{
                                checkingAttendance
                                    ? 'Checking...'
                                    : 'Check again'
                            }}
                        </Button>
                        <Button
                            v-if="noReceipt"
                            variant="outline"
                            class="h-12 w-full"
                            @click="reviewBeforeRetry"
                            >Review history before retrying</Button
                        >
                        <Button
                            v-else
                            as-child
                            variant="outline"
                            class="h-12 w-full"
                            ><Link :href="history()"
                                >View attendance history</Link
                            ></Button
                        >
                    </template>
                    <Button
                        variant="ghost"
                        class="h-11 w-full"
                        @click="closeFlow"
                        >Close</Button
                    >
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
