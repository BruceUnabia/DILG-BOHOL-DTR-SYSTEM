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
        label: 'Access codes',
        count: props.stats.pendingAccessCodes ?? 0,
        href: accessCodes(),
        icon: KeyRound,
        tone: 'bg-blue-100 text-blue-800',
    },
    {
        label: 'Corrections',
        count: props.stats.pendingCorrections,
        href: corrections({ query: { review: 1 } }),
        icon: FilePenLine,
        tone: 'bg-violet-100 text-violet-800',
    },
    {
        label: 'Official Business',
        count: props.stats.pendingOutsideWork,
        href: outsideWork({ query: { status: 'awaiting', review: 1 } }),
        icon: BriefcaseBusiness,
        tone: 'bg-emerald-100 text-emerald-800',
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
    <div class="min-w-0 bg-card text-card-foreground">
        <Head title="HR dashboard" />
        <header
            class="relative isolate overflow-hidden bg-linear-to-r from-[#eff8fd] to-[#dbf0ff] text-[#103960] dark:from-[#17314f] dark:to-[#245470] dark:text-white"
        >
            <svg
                aria-hidden="true"
                class="absolute right-0 bottom-0 -z-10 h-24 w-2/3 sm:h-full sm:w-[44%]"
                viewBox="0 0 540 194"
                preserveAspectRatio="xMaxYMax meet"
            >
                <circle cx="318" cy="78" r="69" fill="#ffdd861f" />
                <circle cx="318" cy="78" r="56" fill="#ffdd8633" />
                <circle cx="318" cy="78" r="43" fill="#ffcd68" />
                <path
                    fill="white"
                    d="M70 80a5 5 0 0 1 0-10h12a16 16 0 0 1 31-2 11 11 0 0 1 18 2h6a5 5 0 0 1 0 10ZM430 52a5 5 0 0 1 0-10h12a16 16 0 0 1 31-2 11 11 0 0 1 18 2h6a5 5 0 0 1 0 10Z"
                />
                <path
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    d="M200 59q4-7 10-2 4-7 10-3m7-14q3-5 7-2 3-5 7-2"
                />
                <path fill="#a9d5cf" d="M15 194Q94 98 172 194" />
                <path
                    fill="#80beb0"
                    d="M102 194Q191 42 282 194M276 194Q351 68 452 194M386 194Q469 36 555 194"
                />
                <path fill="#60a897" d="M62 194Q143 65 231 194" />
                <path fill="#499589" d="M194 194Q283 -15 372 194" />
                <path fill="#388783" d="M323 194Q421 36 510 194" />
                <path fill="#256e73" d="M430 194Q480 66 540 84V194" />
                <path fill="#6fb3ab" d="M0 194Q77 152 158 194" />
                <path fill="#347e81" d="M106 194Q196 103 289 194" />
                <path fill="#215f72" d="M241 194Q328 112 431 194" />
                <path fill="#194e68" d="M362 194Q457 132 540 139V194" />
            </svg>
            <div class="mx-auto max-w-7xl px-5 pt-6 pb-24 sm:px-[5%] sm:py-9">
                <div class="sm:w-3/5">
                    <time
                        :datetime="serverTime"
                        class="flex items-center gap-2 text-sm font-medium"
                        ><CalendarDays class="size-4" />{{
                            formatDate(serverTime)
                        }}</time
                    >
                    <h1
                        class="mt-3 mb-2 text-3xl! font-semibold tracking-tight! wrap-anywhere xl:text-[2.75rem]!"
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
            </div>
        </header>
        <div class="mx-auto max-w-7xl px-5 pb-8 sm:px-[5%]">
            <div
                class="grid gap-6 py-6 lg:grid-cols-[1.35fr_1fr] lg:gap-[5%] lg:border-b lg:py-8"
            >
                <section>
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
                                class="text-sm text-muted-foreground hover:underline"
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
                        class="flex justify-between gap-3 border-t pt-4 text-sm text-muted-foreground lg:justify-start lg:gap-[10%]"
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
                <section
                    class="border-t pt-5 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-[10%]"
                >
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
                                    ? 'bg-amber-100 text-amber-900'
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
                                class="grid size-8 place-items-center rounded-lg"
                                :class="queue.tone"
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
                class="mb-7 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl px-4 py-3 text-sm lg:mt-6"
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
                    class="hover:underline"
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
                    class="border-l border-current/25 pl-3 hover:underline"
                    >{{ stats.unverifiedToday }} unverified</Link
                >
                <button
                    v-if="flags"
                    type="button"
                    class="flex items-center gap-1 font-semibold hover:underline sm:ml-auto"
                    @click="showRecentFlags"
                >
                    See recent flags <ArrowDown class="size-4" />
                </button>
            </div>
            <section
                ref="activitySection"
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
                            class="min-h-9 cursor-pointer rounded-md px-4 py-1.5 text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-card aria-pressed:text-primary aria-pressed:shadow-sm"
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
                                    class="flex items-center gap-2 hover:underline"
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
                            <td>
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
                            <td class="text-right">
                                <Link
                                    class="text-primary tabular-nums hover:underline lg:wrap-anywhere"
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
                    class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >View all attendance <ChevronRight class="size-4"
                /></Link>
            </section>
        </div>
    </div>
</template>
