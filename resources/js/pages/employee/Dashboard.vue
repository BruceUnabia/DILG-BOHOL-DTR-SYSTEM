<script setup lang="ts">
import { Head, Link, router, useHttp } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Briefcase,
    Camera,
    CheckCircle2,
    ClipboardPen,
    Loader2,
    LogIn,
    LogOut,
    MapPin,
    QrCode,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import QrScanner from '@/components/dtr/QrScanner.vue';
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
    formatDate,
    formatDateTime,
    formatTime,
    getCurrentLocation,
} from '@/lib/dtr';
import { dashboard } from '@/routes';
import { access, store } from '@/routes/attendance';
import { store as storePhoto } from '@/routes/attendance/photo';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';
import type { AttendanceSummary, AttendanceTypeValue } from '@/types/dtr';

type Props = {
    employee: {
        employee_code: string;
        full_name: string;
        position: string | null;
        workplace: string | null;
    };
    openTimeIn: AttendanceSummary | null;
    todayTimeIn: AttendanceSummary | null;
    todayTimeOut: AttendanceSummary | null;
    recent: AttendanceSummary[];
    awaitingPhoto: AttendanceSummary | null;
    pendingRequests: { corrections: number; outsideWork: number };
    scannedCode: string | null;
    serverTime: string;
    faceVerificationRequired: boolean;
};

const props = defineProps<Props>();

type Step =
    | 'scan'
    | 'location'
    | 'face-verification'
    | 'face-turn'
    | 'submitting'
    | 'done'
    | 'selfie'
    | 'photo-done'
    | 'error';

const dialogOpen = ref(false);
const step = ref<Step>('scan');
const actionType = ref<AttendanceTypeValue>('time_in');
const workplaceName = ref<string | null>(null);
const manualCode = ref('');
const flowError = ref<string | null>(null);
const recorded = ref<AttendanceSummary | null>(null);
const photoTarget = ref<AttendanceSummary | null>(null);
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
const photoHttp = useHttp<{ photo: File | null }, { data: { id: number } }>({
    photo: null,
});

const isTimedIn = computed(() => props.openTimeIn !== null);
const actionLabel = computed(() =>
    actionType.value === 'time_in' ? 'Time In' : 'Time Out',
);

const statusText = computed(() => {
    if (props.openTimeIn) {
        return `Timed in since ${formatTime(props.openTimeIn.recorded_at)}`;
    }

    return props.todayTimeOut
        ? `Timed out at ${formatTime(props.todayTimeOut.recorded_at)}`
        : 'Not timed in';
});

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

        if (
            !props.faceVerificationRequired &&
            response.data.type === 'time_out'
        ) {
            photoTarget.value = response.data;
            step.value = 'selfie';
        } else {
            step.value = 'done';
        }
    } catch (exception) {
        flowError.value = requestErrorMessage(exception);
        step.value = 'error';
    }
}

function openSelfieFor(record: AttendanceSummary): void {
    photoTarget.value = record;
    recorded.value = null;
    photoHttp.clearErrors();
    step.value = 'selfie';
    dialogOpen.value = true;
}

async function uploadSelfie(file: File): Promise<void> {
    if (!photoTarget.value) {
        return;
    }

    photoHttp.photo = file;

    try {
        const response = await photoHttp.post(
            storePhoto.url(photoTarget.value.id),
        );

        if (response) {
            step.value = 'photo-done';
        }
    } catch (exception) {
        photoHttp.setError('photo', requestErrorMessage(exception));
    }
}

function closeFlow(): void {
    dialogOpen.value = false;
}

watch(dialogOpen, (open) => {
    if (!open && step.value !== 'scan') {
        router.reload({
            only: [
                'openTimeIn',
                'todayTimeIn',
                'todayTimeOut',
                'recent',
                'awaitingPhoto',
            ],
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
    <div class="space-y-4">
        <Head title="Attendance" />
        <!-- Who and when -->
        <section class="rounded-xl border bg-card p-4">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        {{ employee.employee_code }}
                    </p>
                    <h1 class="truncate text-lg font-semibold">
                        {{ employee.full_name }}
                    </h1>
                    <p
                        v-if="employee.position"
                        class="text-sm text-muted-foreground"
                    >
                        {{ employee.position
                        }}<span v-if="employee.workplace">
                            · {{ employee.workplace }}</span
                        >
                    </p>
                </div>
                <span
                    class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold"
                    :class="
                        isTimedIn
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'
                            : 'bg-muted text-muted-foreground'
                    "
                >
                    {{ isTimedIn ? 'ON DUTY' : 'OFF DUTY' }}
                </span>
            </div>
            <p class="mt-3 text-sm">{{ formatDate(serverTime) }}</p>
            <p class="text-sm text-muted-foreground">{{ statusText }}</p>
        </section>

        <!-- Today's entries -->
        <section class="grid grid-cols-2 gap-3">
            <div
                v-for="entry in [
                    { label: 'Time in', record: todayTimeIn },
                    { label: 'Time out', record: todayTimeOut },
                ]"
                :key="entry.label"
                class="rounded-xl border bg-card p-3"
            >
                <p class="text-xs text-muted-foreground">{{ entry.label }}</p>
                <p class="text-xl font-semibold tabular-nums">
                    {{
                        entry.record
                            ? formatTime(entry.record.recorded_at)
                            : '--:--'
                    }}
                </p>
            </div>
        </section>

        <!-- Photo still needed -->
        <section
            v-if="awaitingPhoto"
            class="flex items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-500/40 dark:bg-amber-500/10"
        >
            <Camera
                class="size-5 shrink-0 text-amber-700 dark:text-amber-300"
            />
            <p class="flex-1 text-sm">
                Verification selfie needed for
                <strong>{{ awaitingPhoto.transaction_number }}</strong
                >.
            </p>
            <Button size="sm" @click="openSelfieFor(awaitingPhoto)"
                >Take selfie</Button
            >
        </section>

        <!-- Main action -->
        <Button
            class="h-16 w-full text-lg font-semibold shadow-sm"
            :class="isTimedIn ? 'bg-red-600 text-white hover:bg-red-700' : ''"
            @click="openFlow(isTimedIn ? 'time_out' : 'time_in')"
        >
            <component :is="isTimedIn ? LogOut : LogIn" class="size-6" />
            {{ isTimedIn ? 'Time Out' : 'Time In' }}
        </Button>

        <div class="grid grid-cols-2 gap-3">
            <Button variant="outline" class="h-12" as-child>
                <Link :href="outsideWork()">
                    <Briefcase /> Official Business
                    <span
                        v-if="pendingRequests.outsideWork"
                        class="text-xs text-muted-foreground"
                        >({{ pendingRequests.outsideWork }})</span
                    >
                </Link>
            </Button>
            <Button variant="outline" class="h-12" as-child>
                <Link :href="corrections()">
                    <ClipboardPen /> Correction
                    <span
                        v-if="pendingRequests.corrections"
                        class="text-xs text-muted-foreground"
                        >({{ pendingRequests.corrections }})</span
                    >
                </Link>
            </Button>
        </div>

        <!-- Recent activity -->
        <section class="rounded-xl border bg-card">
            <h2 class="border-b px-4 py-3 text-sm font-semibold">
                Recent activity
            </h2>
            <p
                v-if="recent.length === 0"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                No attendance yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="record in recent"
                    :key="record.id"
                    class="flex items-center gap-3 px-4 py-3"
                >
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">
                            {{ record.type_label }}
                            <span class="font-normal text-muted-foreground"
                                >· {{ record.transaction_number }}</span
                            >
                            <span
                                v-if="record.voided_at"
                                class="ml-1 text-xs text-red-600"
                                >VOIDED</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDateTime(record.recorded_at) }}
                        </p>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ record.workplace?.name }}
                    </p>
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
                    <DialogTitle>
                        <template
                            v-if="step === 'selfie' || step === 'photo-done'"
                            >Verification photo</template
                        >
                        <template v-else>{{ actionLabel }}</template>
                    </DialogTitle>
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
                        <template v-else-if="step === 'selfie'">
                            Take a selfie for
                            {{ photoTarget?.transaction_number }}. It is stamped
                            with server time.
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

                <div v-else-if="step === 'selfie'" class="space-y-3">
                    <p
                        v-if="recorded"
                        class="rounded-lg bg-muted/60 p-3 text-sm"
                    >
                        {{ recorded.type_label }} recorded at
                        {{ formatTime(recorded.recorded_at) }}.
                        {{ recorded.transaction_number }} ·
                        {{ recorded.workplace?.name }}
                    </p>
                    <SelfieCamera
                        :busy="photoHttp.processing"
                        @captured="uploadSelfie"
                    />
                    <p
                        v-if="photoHttp.errors.photo"
                        class="text-sm text-destructive"
                    >
                        {{ photoHttp.errors.photo }}
                    </p>
                    <Button variant="ghost" class="w-full" @click="closeFlow"
                        >Skip for now</Button
                    >
                </div>

                <div
                    v-else-if="step === 'photo-done'"
                    class="space-y-4 text-center"
                >
                    <CheckCircle2 class="mx-auto size-12 text-emerald-600" />
                    <p class="text-lg font-semibold">Photo received</p>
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
