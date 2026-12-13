<script setup lang="ts">
import { Head, Link, router, useHttp } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    Camera,
    CheckCircle2,
    Loader2,
    MapPin,
    QrCode,
} from '@lucide/vue';
import { useNow } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import QrScanner from '@/components/dtr/QrScanner.vue';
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
    formatShortDate,
    formatTime,
    getCurrentLocation,
    todayDate,
} from '@/lib/dtr';
import { dashboard } from '@/routes';
import { access, history, store } from '@/routes/attendance';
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
    recent: AttendanceSummary[];
    pendingRequests: { corrections: number; outsideWork: number };
    scannedCode: string | null;
    serverTime: string;
    faceVerificationRequired: boolean;
};

const props = defineProps<Props>();
const shifts = [
    { key: 'morning', label: 'Morning' },
    { key: 'afternoon', label: 'Afternoon' },
] as const;

const hasTimedOutToday = computed(() =>
    shifts.some(({ key }) => props.todayAttendance[key].timeOut !== null),
);

type Step =
    | 'scan'
    | 'location'
    | 'face-verification'
    | 'face-turn'
    | 'submitting'
    | 'done'
    | 'error';

const dialogOpen = ref(false);
const step = ref<Step>('scan');
const actionType = ref<AttendanceTypeValue>('time_in');
const workplaceName = ref<string | null>(null);
const manualCode = ref('');
const flowError = ref<string | null>(null);
const recorded = ref<AttendanceSummary | null>(null);
const locationNote = ref<string | null>(null);
const faceTurn = ref<'left' | 'right' | null>(null);

const accessHttp = useHttp<
    { code: string; scanned: boolean },
    {
        workplace: { id: number; name: string };
        face_turn: 'left' | 'right' | null;
    }
>({ code: '', scanned: false });
const attendanceHttp = useHttp<
    {
        type: AttendanceTypeValue;
        latitude: number | null;
        longitude: number | null;
        accuracy: number | null;
        location_error: string | null;
        device_id: string | null;
        face_capture: File | null;
        face_followup: File | null;
    },
    { data: AttendanceSummary }
>({
    type: 'time_in',
    latitude: null,
    longitude: null,
    accuracy: null,
    location_error: null,
    device_id: null,
    face_capture: null,
    face_followup: null,
});
const currentTime = useNow({ interval: 15000 });
const missedTimeIn = computed(() =>
    props.openTimeIn &&
    props.openTimeIn.effective_at.slice(0, 10) < todayDate(currentTime.value)
        ? props.openTimeIn
        : null,
);
const isTimedIn = computed(
    () => props.openTimeIn !== null && !missedTimeIn.value,
);
const actionLabel = computed(() =>
    actionType.value === 'time_in' ? 'Time In' : 'Time Out',
);

function requestErrorMessage(exception: unknown): string {
    const status = (exception as { response?: { status?: number } })?.response
        ?.status;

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
    manualCode.value = '';
    accessHttp.clearErrors();
    attendanceHttp.clearErrors();
    attendanceHttp.face_capture = null;
    attendanceHttp.face_followup = null;
    faceTurn.value = null;
    dialogOpen.value = true;
}

async function redeem(code: string, scanned = false): Promise<void> {
    if (!code.trim()) {
        return;
    }

    accessHttp.code = code.trim();
    accessHttp.scanned = scanned;

    try {
        const response = await accessHttp.post(access.url());

        if (!response) {
            return;
        }

        workplaceName.value = response.workplace.name;
        faceTurn.value = response.face_turn;
        step.value = 'location';
    } catch (exception) {
        accessHttp.setError('code', requestErrorMessage(exception));
    }
}

async function useRealLocation(): Promise<void> {
    step.value = 'submitting';
    locationNote.value = 'Getting your location…';
    const location = await getCurrentLocation();

    await submitAttendance(
        location.ok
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
              },
    );
}

async function submitAttendance(location: {
    latitude: number | null;
    longitude: number | null;
    accuracy: number | null;
    location_error: string | null;
}): Promise<void> {
    Object.assign(attendanceHttp, {
        type: actionType.value,
        device_id: deviceId(),
        ...location,
    });

    if (props.faceVerificationRequired) {
        step.value = 'face-verification';
        return;
    }

    await recordAttendance();
}

function captureFront(file: File): void {
    attendanceHttp.face_capture = file;
    step.value = 'face-turn';
}

async function recordAttendance(followup: File | null = null): Promise<void> {
    attendanceHttp.face_followup = followup;
    step.value = 'submitting';
    locationNote.value = followup
        ? 'Verifying face and recording attendance…'
        : 'Recording attendance…';

    try {
        const response = await attendanceHttp.post(store.url());

        if (!response) {
            flowError.value =
                Object.values(attendanceHttp.errors)[0] ??
                'Attendance was not recorded.';
            step.value = 'error';

            return;
        }

        recorded.value = response.data;
        step.value = 'done';
    } catch (exception) {
        flowError.value = requestErrorMessage(exception);
        step.value = 'error';
    } finally {
        attendanceHttp.face_capture = null;
        attendanceHttp.face_followup = null;
    }
}

function closeFlow(): void {
    dialogOpen.value = false;
}

watch(dialogOpen, (open) => {
    if (!open && step.value !== 'scan') {
        attendanceHttp.face_capture = null;
        attendanceHttp.face_followup = null;
        router.reload({
            only: ['openTimeIn', 'todayAttendance', 'recent'],
        });
    }
});

onMounted(() => {
    if (props.scannedCode) {
        // Opened from the printed QR code with the phone's camera app.
        window.history.replaceState({}, '', dashboard.url());
        openFlow(isTimedIn.value ? 'time_out' : 'time_in');
        void redeem(props.scannedCode, true);
    }
});
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-2 lg:gap-8">
        <Head title="Attendance" />
        <div class="grid min-w-0 gap-3">
            <section
                class="dilg-brand-panel rounded-xl p-4 sm:p-5"
                aria-label="Current attendance"
            >
                <ShiftClock :server-time="serverTime">
                    <h1
                        class="my-1 text-2xl leading-tight font-bold sm:text-3xl"
                    >
                        {{
                            isTimedIn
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
                <table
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
                    will count toward your DTR after HR approval.
                </p>
                <Button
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
                        >Correction <ArrowRight aria-hidden="true"
                    /></Link>
                </Button>
            </div>
            <Button
                :variant="missedTimeIn ? 'outline' : 'default'"
                class="h-12 w-full rounded-lg text-base font-semibold"
                @click="openFlow(isTimedIn ? 'time_out' : 'time_in')"
            >
                {{ isTimedIn ? 'Time Out' : 'Time In' }}
                <ArrowRight aria-hidden="true" />
            </Button>
            <div class="grid grid-cols-2 gap-2">
                <Button
                    variant="secondary"
                    class="min-h-11 rounded-lg px-1 text-xs sm:text-sm"
                    as-child
                >
                    <Link :href="outsideWork()"
                        >Official Business ·
                        {{ pendingRequests.outsideWork }}</Link
                    >
                </Button>
                <Button
                    variant="secondary"
                    class="min-h-11 rounded-lg px-1 text-xs sm:text-sm"
                    as-child
                >
                    <Link :href="corrections()"
                        >Corrections · {{ pendingRequests.corrections }}</Link
                    >
                </Button>
            </div>
        </div>
        <section class="min-w-0 lg:rounded-xl lg:border lg:bg-card lg:px-5">
            <div class="flex items-center justify-between">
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
                    class="flex items-center justify-between gap-3 py-3"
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
                            {{ formatShortDate(record.recorded_at)
                            }}<span v-if="record.workplace">
                                · {{ record.workplace.name }}</span
                            >
                        </p>
                    </div>
                    <time
                        :datetime="record.recorded_at"
                        class="shrink-0 text-sm font-semibold tabular-nums"
                        >{{ formatTime(record.recorded_at) }}</time
                    >
                </li>
            </ul>
        </section>
        <!-- Attendance flow -->
        <Dialog v-model:open="dialogOpen">
            <DialogContent
                class="max-h-[92svh] overflow-y-auto sm:max-w-md"
                @interact-outside="(event: Event) => event.preventDefault()"
            >
                <DialogHeader>
                    <DialogTitle>{{ actionLabel }}</DialogTitle>
                    <DialogDescription>
                        <template v-if="step === 'scan'"
                            >Scan the workplace QR code to continue.</template
                        >
                        <template
                            v-else-if="
                                step === 'location' || step === 'submitting'
                            "
                        >
                            Code accepted for
                            <strong>{{ workplaceName }}</strong
                            >.
                        </template>
                    </DialogDescription>
                </DialogHeader>

                <!-- 1. Scan -->
                <div v-if="step === 'scan'" class="space-y-4">
                    <QrScanner
                        v-if="!accessHttp.processing"
                        @decoded="(code) => redeem(code, true)"
                    />
                    <div v-else class="grid h-40 place-items-center">
                        <Loader2
                            class="size-8 animate-spin text-muted-foreground"
                        />
                    </div>

                    <form
                        class="space-y-2"
                        @submit.prevent="redeem(manualCode)"
                    >
                        <Label for="manual-code"
                            >Can't scan? Enter a temporary access code</Label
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
                    <p
                        v-if="accessHttp.errors.code"
                        class="flex gap-2 rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300"
                    >
                        <AlertTriangle class="size-4 shrink-0" />
                        {{ accessHttp.errors.code }}
                    </p>
                </div>

                <div v-else-if="step === 'location'" class="space-y-4">
                    <p class="text-sm text-muted-foreground">
                        Your location is used to validate this attendance entry.
                    </p>
                    <Button
                        class="h-12 w-full text-base"
                        @click="useRealLocation"
                    >
                        <MapPin /> Continue with location
                    </Button>
                </div>

                <div v-else-if="step === 'face-verification'" class="space-y-3">
                    <p class="text-sm text-muted-foreground">
                        Look straight at the camera and take a photo.
                    </p>
                    <SelfieCamera
                        key="front"
                        :busy="attendanceHttp.processing"
                        @captured="captureFront"
                    />
                </div>
                <div v-else-if="step === 'face-turn'" class="space-y-3">
                    <p class="text-sm text-muted-foreground">
                        Turn your head toward the
                        <strong>{{ faceTurn }}</strong> edge of the camera
                        preview and take a second photo.
                    </p>
                    <SelfieCamera
                        key="turn"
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
                    <p class="text-sm text-muted-foreground">
                        {{ locationNote }}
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
                            {{ formatTime(recorded.recorded_at) }}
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
