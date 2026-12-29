<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    BriefcaseBusiness,
    CalendarDays,
    ChevronRight,
    FilePenLine,
    KeyRound,
    MapPinCheckInside,
} from '@lucide/vue';
import { computed, ref, useTemplateRef } from 'vue';
import GeofenceBadge from '@/components/dtr/GeofenceBadge.vue';
import { getInitials } from '@/composables/useInitials';
import {
    formatDate,
    formatDateTime,
    formatMeters,
    formatShortDate,
    formatTime,
    todayDate,
} from '@/lib/dtr';
import { index as accessCodes } from '@/routes/admin/access-codes';
import {
    index as attendance,
    show as showRecord,
} from '@/routes/admin/attendance';
import { index as corrections } from '@/routes/admin/corrections';
import {
    index as employees,
    show as employeeProfile,
} from '@/routes/admin/employees';
import { index as outsideWork } from '@/routes/admin/outside-work';
import type { AttendanceRecord, DashboardStats } from '@/types/dtr';

const props = defineProps<{
    stats: DashboardStats;
    records: AttendanceRecord[];
    serverTime: string;
}>();
const page = usePage();
const firstName = computed(
    () => page.props.auth.user.name.trim().split(/\s+/)[0],
);
const greeting = computed(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-US', {
            timeZone: page.props.timezone,
            hour: 'numeric',
            hourCycle: 'h23',
        }).format(new Date(props.serverTime)),
    );
    if (hour < 12) return 'Maayong buntag';
    if (hour < 18) return 'Maayong hapon';
    return 'Maayong gabii';
});
const today = computed(() => todayDate(new Date(props.serverTime)));
const todayQuery = computed(() => ({
    date_basis: 'recorded',
    date_from: today.value,
    date_to: today.value,
}));
const queues = computed(() => [
    {
        label: 'Access Codes',
        count: props.stats.pendingAccessCodes ?? 0,
        href: accessCodes(),
        icon: KeyRound,
    },
    {
        label: 'Corrections',
        count: props.stats.pendingCorrections,
        href: corrections({ query: { review: 1 } }),
        icon: FilePenLine,
    },
    {
        label: 'Official Business',
        count: props.stats.pendingOutsideWork,
        href: outsideWork({ query: { status: 'awaiting', review: 1 } }),
        icon: BriefcaseBusiness,
    },
]);
const pending = computed(() =>
    queues.value.reduce((total, queue) => total + queue.count, 0),
);
const flags = computed(
    () => props.stats.outsideToday + props.stats.unverifiedToday,
);
const flaggedOnly = ref(false);
const activity = useTemplateRef('activity');
const visibleRecords = computed(() =>
    flaggedOnly.value
        ? props.records.filter(
              (record) =>
                  !record.voided_at && record.geofence_status !== 'within',
          )
        : props.records,
);

const activitySection = useTemplateRef('activitySection');
const minimumHeight = ref<string>();

function filterActivity(flagged: boolean): void {
    if (flagged === flaggedOnly.value) return;

    // Keep the controls in place when fewer rows would clamp the page scroll.
    const section = activitySection.value;
    minimumHeight.value =
        flagged && section
            ? Math.max(
                  0,
                  window.innerHeight - section.getBoundingClientRect().top,
              ) + 'px'
            : undefined;
    flaggedOnly.value = flagged;
}

function showRecentFlags(): void {
    filterActivity(true);
    activity.value?.focus();
}
</script>

<template>
    <div class="mx-auto grid w-full max-w-7xl min-w-0 gap-4 p-4 md:p-6">
        <Head title="HR dashboard" />
        <header
            class="dashboard-intro relative isolate overflow-hidden rounded-xl border bg-card p-4 sm:p-6"
        >
            <div class="sm:max-w-[75%]">
                <time
                    :datetime="serverTime"
                    class="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    ><CalendarDays class="size-4" />{{
                        formatDate(serverTime)
                    }}</time
                >
                <h1
                    class="mt-2 mb-1 font-semibold tracking-tight wrap-anywhere"
                >
                    {{ greeting }}, {{ firstName }}!
                </h1>
                <p v-if="pending">
                    You have
                    <strong
                        >{{ pending }}
                        {{ pending === 1 ? 'request' : 'requests' }}</strong
                    >
                    to review.
                </p>
                <p v-else>You're all caught up on requests.</p>
            </div>
        </header>
        <div class="grid min-w-0 gap-4">
            <div class="grid gap-4 lg:grid-cols-[1.2fr_1fr]">
                <section class="min-w-0 rounded-xl border bg-card p-4 sm:p-5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-xl font-semibold tracking-tight">
                            Attendance today
                        </h2>
                        <time
                            :datetime="serverTime"
                            class="text-sm font-medium text-emerald-700 dark:text-emerald-400"
                            >As of {{ formatTime(serverTime) }}</time
                        >
                    </div>
                    <div class="my-5 flex items-center gap-4">
                        <strong
                            class="text-5xl font-semibold tracking-tight text-primary sm:text-6xl"
                            >{{ stats.currentlyClockedIn }}</strong
                        >
                        <div>
                            <p class="font-semibold">clocked in now</p>
                            <Link
                                :href="employees()"
                                class="text-sm text-muted-foreground hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                                >{{ stats.totalEmployees }} active
                                {{
                                    stats.totalEmployees === 1
                                        ? 'employee'
                                        : 'employees'
                                }}</Link
                            >
                        </div>
                    </div>
                    <div
                        class="flex flex-wrap justify-between gap-3 border-t pt-4 text-sm text-muted-foreground lg:justify-start lg:gap-[8%]"
                    >
                        <Link
                            v-for="type in ['time_in', 'time_out']"
                            :key="type"
                            :href="
                                attendance({ query: { ...todayQuery, type } })
                            "
                            class="hover:underline"
                        >
                            <strong
                                class="block text-2xl font-semibold text-card-foreground"
                                >{{
                                    type === 'time_in'
                                        ? stats.todayTimeIns
                                        : stats.todayTimeOuts
                                }}</strong
                            >
                            {{ type === 'time_in' ? 'Time-ins' : 'Time-outs' }}
                        </Link>
                        <div>
                            <strong
                                class="block text-2xl font-semibold text-card-foreground"
                                >{{ flags }}</strong
                            >Location flags
                        </div>
                    </div>
                </section>
                <section class="min-w-0 rounded-xl border bg-card p-4 sm:p-5">
                    <div
                        class="mb-2 flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-xl font-semibold tracking-tight">
                            Ready for review
                        </h2>
                        <span
                            class="rounded-full px-3 py-1 text-xs font-semibold"
                            :class="
                                pending
                                    ? 'bg-amber-50 text-amber-900 dark:bg-amber-500/10 dark:text-amber-300'
                                    : 'bg-muted'
                            "
                            >{{ pending }}
                            {{ pending === 1 ? 'request' : 'requests' }}</span
                        >
                    </div>
                    <div class="divide-y">
                        <Link
                            v-for="queue in queues"
                            :key="queue.label"
                            :href="queue.href"
                            class="flex items-center gap-3 py-2.5 text-sm font-medium hover:text-primary hover:underline"
                        >
                            <span
                                class="grid size-8 shrink-0 place-items-center rounded-lg bg-muted text-primary"
                                ><component :is="queue.icon" class="size-4.5"
                            /></span>
                            {{ queue.label
                            }}<strong class="ml-auto text-lg font-semibold">{{
                                queue.count
                            }}</strong
                            ><ChevronRight
                                class="size-4 text-muted-foreground"
                            />
                        </Link>
                    </div>
                </section>
            </div>
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border px-4 py-3 text-sm"
                :class="
                    flags
                        ? 'bg-amber-50 text-amber-950 dark:bg-amber-950 dark:text-amber-100'
                        : 'bg-muted'
                "
            >
                <h2
                    class="flex w-full items-center gap-2 font-semibold sm:w-auto"
                >
                    <MapPinCheckInside class="size-5" />Location flags today
                </h2>
                <Link
                    :href="
                        attendance({
                            query: {
                                ...todayQuery,
                                geofence_status: 'outside',
                            },
                        })
                    "
                    class="hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                    >{{ stats.outsideToday }} outside geofence</Link
                >
                <Link
                    :href="
                        attendance({
                            query: {
                                ...todayQuery,
                                geofence_status: 'unverified',
                            },
                        })
                    "
                    class="border-l border-current/25 pl-3 hover:underline max-md:inline-flex max-md:min-h-11 max-md:items-center"
                    >{{ stats.unverifiedToday }} unverified</Link
                >
                <button
                    v-if="flags"
                    type="button"
                    class="flex min-h-11 items-center gap-1 font-semibold hover:underline sm:ml-auto"
                    @click="showRecentFlags"
                >
                    See recent flags <ArrowDown class="size-4" />
                </button>
            </div>
            <section
                ref="activitySection"
                class="min-w-0 rounded-xl border bg-card p-4 sm:p-5"
                aria-labelledby="activity-title"
                :style="{ minHeight: minimumHeight }"
            >
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-2"
                >
                    <h2
                        id="activity-title"
                        ref="activity"
                        tabindex="-1"
                        class="scroll-mt-20 text-xl font-semibold tracking-tight"
                    >
                        Latest activity
                    </h2>
                    <div
                        role="group"
                        aria-label="Filter latest activity"
                        class="flex rounded-lg bg-muted p-1 text-xs font-semibold"
                    >
                        <button
                            v-for="filter in ['All', 'Flagged']"
                            :key="filter"
                            type="button"
                            class="min-h-11 cursor-pointer rounded-md px-4 py-1.5 text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-card aria-pressed:text-primary aria-pressed:shadow-sm"
                            :aria-pressed="
                                flaggedOnly === (filter === 'Flagged')
                            "
                            @click="filterActivity(filter === 'Flagged')"
                        >
                            {{ filter }}
                        </button>
                    </div>
                </div>
                <table class="block w-full text-sm lg:table lg:table-fixed">
                    <thead
                        class="hidden text-left text-xs text-muted-foreground lg:table-header-group"
                    >
                        <tr class="border-b [&>th]:py-2 [&>th]:font-medium">
                            <th class="w-[33%]">Employee</th>
                            <th class="w-[13%]">Action</th>
                            <th class="w-[18%]">Server time</th>
                            <th>Location</th>
                            <th class="w-[17%] text-right">Transaction</th>
                        </tr>
                    </thead>
                    <tbody class="block divide-y lg:table-row-group">
                        <tr
                            v-for="record in visibleRecords"
                            :key="record.id"
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-1 py-3 lg:table-row lg:[&>td]:py-3"
                        >
                            <td class="row-span-2 pr-2">
                                <Link
                                    v-if="record.employee"
                                    :href="employeeProfile(record.employee.id)"
                                    class="flex min-h-11 items-center gap-2 hover:underline"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                        >{{
                                            getInitials(
                                                record.employee.full_name,
                                            )
                                        }}</span
                                    >
                                    <EmployeeIdentity
                                        :name="record.employee.full_name"
                                        :office="
                                            record.employee.assigned_office
                                        "
                                /></Link>
                                <span v-else>Unknown employee</span>
                            </td>
                            <td
                                class="col-start-2 row-start-2 text-right lg:text-left"
                            >
                                {{ record.type_label
                                }}<span
                                    v-if="record.voided_at"
                                    class="block text-xs text-destructive"
                                    >Voided</span
                                >
                            </td>
                            <td
                                class="col-start-2 row-start-1 text-right lg:text-left"
                            >
                                <time
                                    :datetime="record.recorded_at"
                                    :title="formatDateTime(record.recorded_at)"
                                    >{{ formatTime(record.recorded_at)
                                    }}<span
                                        v-if="
                                            todayDate(
                                                new Date(record.recorded_at),
                                            ) !== today
                                        "
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            formatShortDate(record.recorded_at)
                                        }}</span
                                    ></time
                                >
                            </td>
                            <td class="max-sm:col-span-2 max-sm:mt-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <GeofenceBadge
                                        :status="record.geofence_status"
                                    /><span
                                        v-if="record.distance_meters !== null"
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            formatMeters(record.distance_meters)
                                        }}</span
                                    >
                                </div>
                            </td>
                            <td
                                class="text-right max-sm:col-span-2 max-sm:text-left"
                            >
                                <Link
                                    class="wrap-anywhere text-primary tabular-nums underline-offset-4 hover:underline max-sm:inline-flex max-sm:min-h-11 max-sm:items-center max-sm:underline"
                                    :href="showRecord(record.id)"
                                    >{{ record.transaction_number }}</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="!visibleRecords.length"
                    role="status"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    {{
                        flaggedOnly
                            ? 'No location flags in the latest transactions.'
                            : 'No attendance recorded yet.'
                    }}
                </p>
                <Link
                    :href="attendance()"
                    class="mt-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >View all attendance <ChevronRight class="size-4"
                /></Link>
            </section>
        </div>
    </div>
</template>

<style scoped>
.dashboard-intro::after {
    position: absolute;
    z-index: -1;
    inset: 0 0 0 auto;
    width: 46%;
    content: '';
    background: repeating-radial-gradient(
        circle at 80% 120%,
        transparent 0 12px,
        var(--dilg-gold) 12px 13px
    );
    mask-image: linear-gradient(to left, rgb(0 0 0 / 42%), transparent);
}
@media (width < 40rem) {
    .dashboard-intro::after {
        display: none;
    }
}
</style>
