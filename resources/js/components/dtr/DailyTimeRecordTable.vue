<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Camera, FileText } from '@lucide/vue';
import { computed, ref } from 'vue';
import AttendancePhoto from '@/components/dtr/AttendancePhoto.vue';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { formatDate, formatDateTime, formatMeters } from '@/lib/dtr';
import { photo, show } from '@/routes/admin/attendance';
import type { DailyTimeRecordDay } from '@/types/dtr';

const props = defineProps<{
    employeeName?: string;
    rows: DailyTimeRecordDay[];
    showFullDate: boolean;
}>();

const selectedDay = ref<DailyTimeRecordDay | null>(null);

const weekdays = new Intl.DateTimeFormat('en-US', {
    weekday: 'short',
    timeZone: 'UTC',
});
const dates = computed(
    () =>
        new Intl.DateTimeFormat('en-US', {
            day: 'numeric',
            month: props.showFullDate ? 'short' : undefined,
            timeZone: 'UTC',
        }),
);
const entries = computed(() =>
    props.rows.map((row) => {
        const date = new Date(row.date + 'T00:00:00Z');
        return {
            ...row,
            label: dates.value.format(date),
            weekday: weekdays.format(date),
            weekend: row.fullDay === 'SATURDAY' || row.fullDay === 'SUNDAY',
        };
    }),
);
const sessions = [
    { period: 'morning', start: 0 },
    { period: 'afternoon', start: 2 },
] as const;
</script>

<template>
    <div
        class="max-w-full rounded-lg border sm:max-h-[65svh] sm:overflow-auto"
        role="region"
        aria-label="Daily Time Record entries"
        tabindex="0"
    >
        <ul class="divide-y text-sm tabular-nums sm:hidden print:hidden">
            <li v-for="row in entries" :key="row.date" class="p-3">
                <div class="flex items-center justify-between gap-2">
                    <time :datetime="row.date" class="font-semibold">{{
                        formatDate(row.date)
                    }}</time>
                    <button
                        v-if="row.evidence?.length"
                        type="button"
                        class="inline-flex min-h-11 items-center gap-2 rounded-md border px-3 font-medium"
                        :aria-label="'Review entries for ' + row.date"
                        @click="selectedDay = row"
                    >
                        <FileText class="size-4" />Details
                    </button>
                </div>
                <p
                    v-if="row.fullDay"
                    class="mt-1 wrap-anywhere text-muted-foreground"
                >
                    {{ row.weekend ? row.weekday : row.fullDay }}
                </p>
                <div
                    v-else
                    class="mt-2 grid grid-cols-[auto_1fr_1fr] items-center gap-2 text-center"
                >
                    <span /><span class="text-muted-foreground">Time in</span
                    ><span class="text-muted-foreground">Time out</span>
                    <template v-for="session in sessions" :key="session.period">
                        <span class="font-medium">{{
                            session.start === 0 ? 'AM' : 'PM'
                        }}</span>
                        <span
                            v-if="row[session.period]"
                            class="col-span-2 text-left wrap-anywhere"
                            >{{ row[session.period] }}</span
                        >
                        <template v-else
                            ><span
                                v-for="i in [session.start, session.start + 1]"
                                :key="i"
                                class="text-base"
                                >{{ row.punches[i] || '\u2014' }}</span
                            ></template
                        >
                    </template>
                </div>
            </li>
        </ul>
        <table
            class="hidden w-full table-fixed border-separate border-spacing-0 text-center text-xs tabular-nums sm:table sm:text-sm print:table"
        >
            <thead
                class="sticky top-0 z-10 bg-muted text-xs [&_th]:border-b [&_th]:px-1 [&_th]:py-2 [&_th]:font-semibold"
            >
                <tr>
                    <th
                        scope="col"
                        rowspan="2"
                        class="w-[21%] border-r sm:w-32"
                    >
                        Day
                    </th>
                    <th colspan="2" scope="colgroup" class="border-r">
                        Morning
                    </th>
                    <th colspan="2" scope="colgroup">Afternoon</th>
                </tr>
                <tr class="text-muted-foreground">
                    <th
                        v-for="(label, index) in [
                            'Time in',
                            'Time out',
                            'Time in',
                            'Time out',
                        ]"
                        :key="index"
                        scope="col"
                        :class="{ 'border-r': index === 1 }"
                    >
                        {{ label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in entries"
                    :key="row.date"
                    class="hover:bg-accent/40 [&:not(:last-child)>*]:border-b [&>*]:px-1 [&>*]:py-2"
                    :class="{
                        'bg-muted/50 text-muted-foreground': row.weekend,
                    }"
                >
                    <th scope="row" class="border-r font-medium">
                        <time
                            :datetime="row.date"
                            class="inline-flex flex-col items-center gap-x-2 sm:flex-row"
                        >
                            <span>{{ row.label }}</span
                            ><span
                                class="text-xs font-normal text-muted-foreground"
                                >{{ row.weekday }}</span
                            >
                        </time>
                        <button
                            v-if="row.evidence?.length"
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-md text-primary hover:bg-primary/10 focus-visible:ring-2 print:hidden"
                            :aria-label="'Review attendance for ' + row.date"
                            title="Review transactions and photos"
                            @click="selectedDay = row"
                        >
                            <Camera
                                v-if="row.evidence.some((item) => item.photo)"
                                class="size-4"
                            />
                            <FileText
                                v-else
                                class="size-4 text-muted-foreground"
                            />
                        </button>
                    </th>
                    <td
                        v-if="row.fullDay"
                        colspan="4"
                        class="wrap-anywhere"
                        :class="
                            row.weekend
                                ? 'text-xs capitalize'
                                : 'bg-primary/5 font-medium text-primary'
                        "
                    >
                        {{
                            row.weekend
                                ? row.fullDay.toLowerCase()
                                : row.fullDay
                        }}
                    </td>
                    <template v-else>
                        <template
                            v-for="session in sessions"
                            :key="session.period"
                        >
                            <td
                                v-if="row[session.period]"
                                colspan="2"
                                class="bg-primary/5 font-medium wrap-anywhere text-primary"
                                :class="{ 'border-r': session.start === 0 }"
                            >
                                {{ row[session.period] }}
                            </td>
                            <template v-else>
                                <td
                                    v-for="index in [
                                        session.start,
                                        session.start + 1,
                                    ]"
                                    :key="index"
                                    :class="{
                                        'border-r': index === 1,
                                        'text-muted-foreground':
                                            !row.punches[index],
                                    }"
                                >
                                    {{ row.punches[index] || '—' }}
                                </td>
                            </template>
                        </template>
                    </template>
                </tr>
            </tbody>
        </table>
        <Dialog :open="!!selectedDay" @update:open="selectedDay = null">
            <DialogContent
                v-if="selectedDay"
                class="max-h-[88svh] overflow-y-auto sm:max-w-2xl"
            >
                <DialogTitle
                    >{{ employeeName }} ·
                    {{ formatDate(selectedDay.date) }}</DialogTitle
                >
                <DialogDescription
                    >Original attendance transactions for this
                    day</DialogDescription
                >
                <article
                    v-for="item in selectedDay.evidence"
                    :key="item.id"
                    class="space-y-2 rounded-xl border p-4 text-sm"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <strong
                            >{{ item.type }} ·
                            {{ formatDateTime(item.effective) }}</strong
                        >
                        <Link
                            :href="show(item.id)"
                            class="text-primary underline"
                            >{{ item.transaction }}</Link
                        >
                    </div>
                    <p class="text-muted-foreground">
                        {{ item.workplace }} · {{ item.source }}
                        <span v-if="item.distance !== null">
                            · {{ formatMeters(item.distance) }} from
                            center</span
                        >
                    </p>
                    <p v-if="item.recorded !== item.effective">
                        Recorded {{ formatDateTime(item.recorded) }}
                    </p>
                    <p class="text-xs font-medium">
                        {{ item.photo ?? 'No photo for this transaction' }}
                    </p>
                    <AttendancePhoto
                        v-if="item.photo"
                        :url="photo.url(item.id)"
                    />
                </article>
            </DialogContent>
        </Dialog>
    </div>
</template>
