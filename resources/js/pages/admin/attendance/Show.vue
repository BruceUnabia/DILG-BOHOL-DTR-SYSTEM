<script setup lang="ts">
import { useListContext } from '@/composables/useListContext';
import { ArrowLeft } from '@lucide/vue';
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AuditEntry from '@/components/dtr/AuditEntry.vue';
import AttendancePhoto from '@/components/dtr/AttendancePhoto.vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatMeters } from '@/lib/dtr';
import { index, show } from '@/routes/admin/attendance';
import { show as showCode } from '@/routes/admin/access-codes';
import { show as employeeProfile } from '@/routes/admin/employees';
import type { AttendanceRecord, Workplace } from '@/types/dtr';

const props = defineProps<{
    record: AttendanceRecord;
    photoUrl: string | null;
    workplace: Workplace;
    device: {
        platform: string | null;
        user_agent: string | null;
        device_uuid: string;
        first_seen_at: string;
    } | null;
    accessCode: { id: number; label: string | null } | null;
    ipAddress: string | null;
    pairedRecord: {
        id: number;
        transaction_number: string;
        type_label: string;
    } | null;
    auditLogs: {
        id: number;
        action: string;
        message: string;
        user: string | null;
        old_values: Record<string, unknown> | null;
        new_values: Record<string, unknown> | null;
        created_at: string;
    }[];
}>();

const record = computed<AttendanceRecord>(() => props.record);

const { returnQuery, restorePosition } = useListContext();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Attendance Records', href: index() }] },
});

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
</script>

<template>
    <div class="flex flex-col gap-4 p-4 md:p-6">
        <Head :title="record.transaction_number" />
        <Link
            :href="index({ query: returnQuery })"
            @success="restorePosition"
            class="inline-flex min-h-11 w-fit items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
            ><ArrowLeft class="size-4" />Back to attendance records</Link
        >
        <div
            class="flex flex-wrap items-start justify-between gap-3 wrap-anywhere"
        >
            <div>
                <p class="text-sm text-muted-foreground">
                    <Link
                        v-if="record.employee"
                        :href="employeeProfile(record.employee.id)"
                        class="text-primary underline-offset-4 hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                        ><EmployeeIdentity
                            :name="record.employee.full_name"
                            :office="record.employee.assigned_office"
                    /></Link>
                </p>
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ record.transaction_number }} — {{ record.type_label }}
                </h1>
                <p
                    v-if="record.voided_at"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    Voided: {{ record.void_reason }}
                </p>
            </div>
            <GeofenceBadge :status="record.geofence_status" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Details -->
            <section class="space-y-4 rounded-xl border bg-card p-4">
                <div>
                    <h2 class="mb-2 text-sm font-semibold">
                        Timestamps (kept separate)
                    </h2>
                    <dl
                        class="grid min-w-0 grid-cols-1 gap-x-4 gap-y-1 text-sm wrap-anywhere min-[480px]:grid-cols-[auto_minmax(0,1fr)] min-[480px]:gap-y-1.5 max-[480px]:[&>dd:not(:last-child)]:mb-2"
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
                    </dl>
                </div>

                <div>
                    <h2 class="mb-2 text-sm font-semibold">Location</h2>
                    <dl
                        class="grid min-w-0 grid-cols-1 gap-x-4 gap-y-1 text-sm wrap-anywhere min-[480px]:grid-cols-[auto_minmax(0,1fr)] min-[480px]:gap-y-1.5 max-[480px]:[&>dd:not(:last-child)]:mb-2"
                    >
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
                        class="grid min-w-0 grid-cols-1 gap-x-4 gap-y-1 text-sm wrap-anywhere min-[480px]:grid-cols-[auto_minmax(0,1fr)] min-[480px]:gap-y-1.5 max-[480px]:[&>dd:not(:last-child)]:mb-2"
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
                            <dd>
                                <Link
                                    :href="showCode(accessCode.id)"
                                    class="text-primary underline"
                                    >{{
                                        accessCode.label ?? 'View code details'
                                    }}</Link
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
                                    class="font-mono text-primary hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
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

            <section class="space-y-2">
                <figure
                    v-if="photoUrl"
                    class="space-y-2 rounded-xl border bg-card p-4"
                >
                    <figcaption class="text-sm font-semibold">
                        Attendance photo · {{ record.photo_location }}
                    </figcaption>
                    <AttendancePhoto :key="photoUrl" :url="photoUrl" />
                </figure>
                <GeofenceMap
                    :workplaces="[workplace]"
                    :points="mapPoints"
                    height-class="h-[420px]"
                />
                <p class="text-xs text-muted-foreground">
                    The blue circle shows the workplace boundary. The dot marks
                    the recorded position.
                </p>
            </section>
        </div>

        <!-- Audit trail -->
        <section v-if="auditLogs.length" class="rounded-xl border bg-card p-4">
            <h2 class="mb-2 text-sm font-semibold">Change history</h2>
            <ul class="space-y-2 text-sm">
                <li
                    v-for="log in auditLogs"
                    :key="log.id"
                    class="rounded-md bg-muted/50 p-2"
                >
                    <p class="text-xs text-muted-foreground">
                        {{ log.user ?? 'System' }} &middot;
                        {{ formatDateTime(log.created_at) }}
                    </p>
                    <AuditEntry :log="log" />
                </li>
            </ul>
        </section>
    </div>
</template>
