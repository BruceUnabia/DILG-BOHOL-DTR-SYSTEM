<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Head, Link, router } from '@inertiajs/vue3';
import { ExternalLink, RefreshCw, ShieldAlert, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import UploadStatusBadge from '@/components/dtr/UploadStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBytes, formatDateTime, formatMeters } from '@/lib/dtr';
import { index, show } from '@/routes/admin/attendance';
import { image, retry, review } from '@/routes/admin/photos';
import type { AttendanceRecord, Workplace } from '@/types/dtr';

const props = defineProps<{
    record: AttendanceRecord;
    workplace: Workplace;
    device: {
        platform: string | null;
        user_agent: string | null;
        device_uuid: string;
        first_seen_at: string;
    } | null;
    accessCode: { id: number; code: string; label: string | null } | null;
    ipAddress: string | null;
    pairedRecord: {
        id: number;
        transaction_number: string;
        type_label: string;
    } | null;
    auditLogs: {
        id: number;
        action: string;
        user: string | null;
        old_values: Record<string, unknown> | null;
        new_values: Record<string, unknown> | null;
        created_at: string;
    }[];
}>();

const record = computed<AttendanceRecord>(() => props.record);

defineOptions({
    layout: { breadcrumbs: [{ title: 'Attendance', href: index() }] },
});

const auth = usePage().props.auth;
const photo = computed(() => record.value.photo ?? null);
const photoSource = ref<'drive' | 'local'>(
    photo.value?.upload_status === 'uploaded' ? 'drive' : 'local',
);
const photoLoadFailed = ref(false);
const reviewNotes = ref(photo.value?.review_notes ?? '');

const photoUrl = computed(() =>
    photo.value
        ? image.url(photo.value.id, { query: { source: photoSource.value } })
        : null,
);

const mapPoints = computed(() =>
    record.value.latitude !== null && record.value.longitude !== null
        ? [
              {
                  id: record.value.id,
                  latitude: record.value.latitude,
                  longitude: record.value.longitude,
                  status: record.value.geofence_status,
                  simulated: record.value.is_simulated,
                  label: `${record.value.transaction_number} · ${formatMeters(record.value.distance_meters)}`,
              },
          ]
        : [],
);

function switchSource(source: 'drive' | 'local'): void {
    photoLoadFailed.value = false;
    photoSource.value = source;
}

function submitReview(status: 'verified' | 'flagged'): void {
    if (!photo.value) {
        return;
    }

    router.post(
        review.url(photo.value.id),
        { review_status: status, review_notes: reviewNotes.value || null },
        { preserveScroll: true },
    );
}

function retryUpload(): void {
    if (photo.value) {
        router.post(retry.url(photo.value.id), {}, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="record.transaction_number" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-sm text-muted-foreground">
                    {{ record.employee?.employee_code }} ·
                    {{ record.employee?.full_name }}
                </p>
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ record.transaction_number }} — {{ record.type_label }}
                </h1>
                <p v-if="record.voided_at" class="text-sm text-red-600">
                    Voided: {{ record.void_reason }}
                </p>
            </div>
            <GeofenceBadge
                :status="record.geofence_status"
                :simulated="record.is_simulated"
            />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Details -->
            <section class="space-y-4 rounded-xl border bg-card p-4">
                <div>
                    <h2 class="mb-2 text-sm font-semibold">
                        Timestamps (kept separate)
                    </h2>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm"
                    >
                        <dt class="text-muted-foreground">
                            Official attendance (server)
                        </dt>
                        <dd class="font-medium">
                            {{ formatDateTime(record.recorded_at) }}
                        </dd>
                        <template v-if="record.is_adjusted">
                            <dt class="text-muted-foreground">
                                Effective (after correction)
                            </dt>
                            <dd class="text-sky-700 dark:text-sky-300">
                                {{ formatDateTime(record.effective_at) }}
                            </dd>
                        </template>
                        <dt class="text-muted-foreground">
                            Photo received by server
                        </dt>
                        <dd>{{ formatDateTime(photo?.received_at) }}</dd>
                        <dt class="text-muted-foreground">
                            Uploaded to Google Drive
                        </dt>
                        <dd>{{ formatDateTime(photo?.uploaded_at) }}</dd>
                    </dl>
                    <p class="mt-2 text-xs text-muted-foreground">
                        "Photo received" is when the server got the file. It
                        does not prove the exact moment the photo was taken.
                    </p>
                </div>

                <div>
                    <h2 class="mb-2 text-sm font-semibold">Location</h2>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm"
                    >
                        <dt class="text-muted-foreground">Face verified</dt>
                        <dd>
                            {{
                                record.face_verified_at
                                    ? formatDateTime(record.face_verified_at)
                                    : '—'
                            }}
                        </dd>
                        <dt class="text-muted-foreground">Workplace</dt>
                        <dd>{{ workplace.name }}</dd>
                        <dt class="text-muted-foreground">Source</dt>
                        <dd>
                            <span
                                v-if="record.location_source === 'simulated'"
                                class="font-semibold text-violet-700 dark:text-violet-300"
                                >SIMULATED (not GPS evidence)</span
                            >
                            <span v-else-if="record.location_source === 'gps'"
                                >Browser GPS</span
                            >
                            <span v-else>None</span>
                        </dd>
                        <dt class="text-muted-foreground">Coordinates</dt>
                        <dd class="font-mono text-xs">
                            {{
                                record.latitude !== null
                                    ? `${record.latitude}, ${record.longitude}`
                                    : '—'
                            }}
                        </dd>
                        <dt class="text-muted-foreground">GPS accuracy</dt>
                        <dd>
                            {{
                                record.gps_accuracy_meters !== null
                                    ? `±${Math.round(record.gps_accuracy_meters)} m`
                                    : '—'
                            }}
                        </dd>
                        <dt class="text-muted-foreground">Distance / radius</dt>
                        <dd>
                            {{ formatMeters(record.distance_meters) }} /
                            {{ record.geofence_radius_meters }} m
                        </dd>
                        <template v-if="record.location_error">
                            <dt class="text-muted-foreground">Location note</dt>
                            <dd class="text-amber-700 dark:text-amber-300">
                                {{ record.location_error }}
                            </dd>
                        </template>
                    </dl>
                </div>

                <div>
                    <h2 class="mb-2 text-sm font-semibold">Transaction</h2>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm"
                    >
                        <dt class="text-muted-foreground">Recorded via</dt>
                        <dd>
                            {{
                                record.source === 'correction'
                                    ? 'Approved correction'
                                    : 'QR / access code scan'
                            }}
                        </dd>
                        <template v-if="accessCode">
                            <dt class="text-muted-foreground">Access code</dt>
                            <dd class="font-mono">
                                {{ accessCode.code }}
                                <span
                                    v-if="accessCode.label"
                                    class="font-sans text-muted-foreground"
                                    >({{ accessCode.label }})</span
                                >
                            </dd>
                        </template>
                        <template v-if="pairedRecord">
                            <dt class="text-muted-foreground">
                                {{
                                    record.type === 'time_in'
                                        ? 'Closed by'
                                        : 'Closes'
                                }}
                            </dt>
                            <dd>
                                <Link
                                    :href="show(pairedRecord.id)"
                                    class="font-mono text-primary hover:underline"
                                    >{{ pairedRecord.transaction_number }}</Link
                                >
                                ({{ pairedRecord.type_label }})
                            </dd>
                        </template>
                        <dt class="text-muted-foreground">Device</dt>
                        <dd>
                            {{ device?.platform ?? '—' }}
                            <span
                                v-if="device"
                                class="font-mono text-xs text-muted-foreground"
                                >{{ device.device_uuid.slice(0, 8) }}</span
                            >
                        </dd>
                        <dt class="text-muted-foreground">IP address</dt>
                        <dd class="font-mono text-xs">
                            {{ ipAddress ?? '—' }}
                        </dd>
                    </dl>
                </div>
            </section>

            <!-- Map -->
            <section class="space-y-2">
                <GeofenceMap
                    :workplaces="[workplace]"
                    :points="mapPoints"
                    height-class="h-[420px]"
                />
                <p class="text-xs text-muted-foreground">
                    Blue circle: geofence radius. Dot: recorded position.
                </p>
            </section>
        </div>

        <!-- Photo -->
        <section
            v-if="
                auth.isHumanResources &&
                record.type === 'time_out' &&
                !record.face_verified_at
            "
            class="rounded-xl border bg-card p-4"
        >
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold">Verification photo</h2>
                <div v-if="photo" class="flex items-center gap-2">
                    <UploadStatusBadge :status="photo.upload_status" />
                    <UploadStatusBadge :status="photo.review_status" />
                </div>
            </div>

            <p v-if="!photo" class="text-sm text-muted-foreground">
                No photo has been submitted for this time-out.
            </p>

            <div v-else class="grid gap-4 lg:grid-cols-[minmax(0,360px)_1fr]">
                <div class="space-y-2">
                    <div class="flex gap-1 rounded-lg bg-muted p-1 text-xs">
                        <button
                            type="button"
                            class="flex-1 rounded-md px-2 py-1"
                            :class="
                                photoSource === 'drive'
                                    ? 'bg-background font-medium shadow-sm'
                                    : 'text-muted-foreground'
                            "
                            :disabled="photo.upload_status !== 'uploaded'"
                            @click="switchSource('drive')"
                        >
                            From Google Drive
                        </button>
                        <button
                            type="button"
                            class="flex-1 rounded-md px-2 py-1"
                            :class="
                                photoSource === 'local'
                                    ? 'bg-background font-medium shadow-sm'
                                    : 'text-muted-foreground'
                            "
                            @click="switchSource('local')"
                        >
                            Local private copy
                        </button>
                    </div>
                    <div class="overflow-hidden rounded-lg border bg-muted">
                        <img
                            v-if="photoUrl && !photoLoadFailed"
                            :key="photoUrl"
                            :src="photoUrl"
                            :alt="`Verification photo ${photo.processed_filename}`"
                            class="w-full"
                            @error="photoLoadFailed = true"
                        />
                        <p v-else class="p-6 text-center text-sm text-red-600">
                            Could not load the photo from
                            {{
                                photoSource === 'drive'
                                    ? 'Google Drive'
                                    : 'local storage'
                            }}.
                        </p>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{
                            photoSource === 'drive'
                                ? 'Downloaded live from Google Drive by file ID through the Drive API.'
                                : "Served from the server's private storage."
                        }}
                    </p>
                </div>

                <div class="space-y-4">
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm"
                    >
                        <dt class="text-muted-foreground">Original filename</dt>
                        <dd class="font-mono text-xs break-all">
                            {{ photo.original_filename }}
                        </dd>
                        <dt class="text-muted-foreground">
                            Processed filename
                        </dt>
                        <dd class="font-mono text-xs break-all">
                            {{ photo.processed_filename }}
                        </dd>
                        <dt class="text-muted-foreground">Size</dt>
                        <dd>
                            {{ formatBytes(photo.file_size) }} ·
                            {{ photo.width }}×{{ photo.height }} ·
                            {{ photo.mime_type }}
                        </dd>
                        <dt class="text-muted-foreground">SHA-256</dt>
                        <dd class="font-mono text-xs break-all">
                            {{ photo.sha256 }}
                        </dd>
                        <dt class="text-muted-foreground">Drive folder</dt>
                        <dd class="font-mono text-xs break-all">
                            {{ photo.drive_folder_path ?? '—' }}
                        </dd>
                        <dt class="text-muted-foreground">Drive file ID</dt>
                        <dd class="font-mono text-xs break-all">
                            {{ photo.drive_file_id ?? '—' }}
                        </dd>
                        <dt class="text-muted-foreground">Upload attempts</dt>
                        <dd>{{ photo.upload_attempts }}</dd>
                        <template v-if="photo.last_upload_error">
                            <dt class="text-muted-foreground">Last error</dt>
                            <dd class="text-xs text-red-600">
                                {{ photo.last_upload_error }}
                            </dd>
                        </template>
                    </dl>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="photo.drive_web_view_link"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a
                                :href="photo.drive_web_view_link"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <ExternalLink /> Open in Google Drive
                            </a>
                        </Button>
                        <Button
                            v-if="photo.upload_status !== 'uploaded'"
                            variant="outline"
                            size="sm"
                            @click="retryUpload"
                        >
                            <RefreshCw /> Retry upload
                        </Button>
                    </div>

                    <div class="space-y-2 rounded-lg border p-3">
                        <p class="text-sm font-medium">Review</p>
                        <Input
                            v-model="reviewNotes"
                            placeholder="Review notes (optional)"
                        />
                        <div class="flex gap-2">
                            <Button
                                size="sm"
                                class="bg-emerald-600 text-white hover:bg-emerald-700"
                                @click="submitReview('verified')"
                            >
                                <ShieldCheck /> Verify
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                @click="submitReview('flagged')"
                            >
                                <ShieldAlert /> Flag
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Audit trail -->
        <section v-if="auditLogs.length" class="rounded-xl border bg-card p-4">
            <h2 class="mb-2 text-sm font-semibold">Change history</h2>
            <ul class="space-y-2 text-sm">
                <li
                    v-for="log in auditLogs"
                    :key="log.id"
                    class="rounded-md bg-muted/50 p-2"
                >
                    <p>
                        <span class="font-mono text-xs">{{ log.action }}</span>
                        by {{ log.user ?? 'system' }} ·
                        {{ formatDateTime(log.created_at) }}
                    </p>
                    <p
                        v-if="log.old_values"
                        class="text-xs text-muted-foreground"
                    >
                        Before: {{ JSON.stringify(log.old_values) }}
                    </p>
                    <p
                        v-if="log.new_values"
                        class="text-xs text-muted-foreground"
                    >
                        After: {{ JSON.stringify(log.new_values) }}
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
