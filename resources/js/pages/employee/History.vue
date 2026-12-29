<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowDownLeft,
    ArrowUpRight,
    ChevronDown,
    SlidersHorizontal,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { formatDate, formatDateTime, formatTime } from '@/lib/dtr';
import { history } from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import type { AttendanceSummary, ResourcePage } from '@/types/dtr';

const props = defineProps<{
    records: ResourcePage<AttendanceSummary>;
    filters: { month?: string; type?: string; status?: string };
}>();

const expanded = ref<number | null>(null);
const form = reactive({
    month: props.filters.month ?? '',
    type: props.filters.type ?? '',
    status: props.filters.status ?? '',
});
const { busy, error, retry, retryable } = useAutoFilters(history.url(), () => ({
    ...form,
}));
const filtered = computed(() => Object.values(props.filters).some(Boolean));
const days = computed(() => {
    const groups = new Map<string, AttendanceSummary[]>();
    for (const record of props.records.data) {
        const date = record.effective_at.slice(0, 10);
        if (!groups.has(date)) {
            groups.set(date, []);
        }
        groups.get(date)?.push(record);
    }
    return Array.from(groups, ([date, entries]) => ({ date, entries }));
});

function openRequest(record: AttendanceSummary): boolean {
    return ['pending', 'endorsed', 'returned'].includes(
        record.latest_correction_status ?? '',
    );
}
function toggle(id: number): void {
    expanded.value = expanded.value === id ? null : id;
}
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="Attendance history" />
        <header class="space-y-1">
            <h1 class="text-xl font-semibold tracking-tight lg:text-2xl">
                Attendance history
            </h1>
            <p class="text-sm text-muted-foreground">
                Select an entry to see its original time or request a
                correction.
            </p>
        </header>
        <section
            aria-label="Attendance records"
            class="space-y-4 sm:rounded-xl sm:border sm:bg-card sm:p-5"
        >
            <div class="flex flex-wrap items-end gap-2 border-b pb-3">
                <Input
                    name="month"
                    type="month"
                    aria-label="Month"
                    v-model="form.month"
                    class="min-h-11 min-w-0 flex-1 basis-40 sm:max-w-52"
                />
                <details class="group contents">
                    <summary
                        class="inline-flex h-11 cursor-pointer list-none items-center gap-2 rounded-md border px-3 text-sm font-medium group-open:bg-accent hover:bg-accent"
                    >
                        <SlidersHorizontal class="size-4" /> Filters<span
                            v-if="filters.type || filters.status"
                            class="size-2 rounded-full bg-primary"
                        ></span>
                    </summary>
                    <div
                        class="order-last grid w-full grid-cols-2 gap-2 text-sm sm:max-w-md"
                    >
                        <label class="grid min-w-0 gap-1"
                            >Transaction
                            <select
                                name="type"
                                v-model="form.type"
                                class="h-11 min-w-0 rounded-md border bg-background px-2"
                            >
                                <option value="">All entries</option>
                                <option value="time_in">Time-in</option>
                                <option value="time_out">Time-out</option>
                            </select>
                        </label>
                        <label class="grid min-w-0 gap-1"
                            >Status
                            <select
                                name="status"
                                v-model="form.status"
                                class="h-11 min-w-0 rounded-md border bg-background px-2"
                            >
                                <option value="">All statuses</option>
                                <option value="adjusted">Adjusted</option>
                                <option value="correction">
                                    Added by correction
                                </option>
                                <option value="missing">
                                    Missing time-out
                                </option>
                                <option value="open">Open correction</option>
                                <option value="voided">Voided</option>
                            </select>
                        </label>
                    </div>
                </details>
                <Link
                    v-if="filtered"
                    class="inline-flex min-h-11 items-center px-1 text-sm text-primary underline"
                    :href="history()"
                    >Reset</Link
                >
                <FilterFeedback
                    :busy="busy"
                    :error="error"
                    :retryable="retryable"
                    @retry="retry"
                />
            </div>
            <div role="status" aria-atomic="true">
                <p
                    v-if="!busy && !error && !days.length"
                    class="border-b py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        filtered
                            ? 'No entries match your filters.'
                            : 'No attendance records yet.'
                    }}
                </p>
                <span v-else-if="!busy && !error" class="sr-only">
                    {{
                        records.data.length === 1
                            ? 'Showing one attendance entry on this page.'
                            : `Showing ${records.data.length} attendance entries on this page.`
                    }}
                </span>
            </div>
            <template v-if="!busy && !error && days.length">
                <table
                    class="w-full table-fixed text-left text-sm tabular-nums max-sm:block"
                >
                    <caption class="sr-only">
                        Attendance entries by DTR date
                    </caption>
                    <thead class="text-muted-foreground max-sm:sr-only">
                        <tr class="[&>th]:pb-2 [&>th]:font-medium">
                            <th scope="col" class="w-32">Time</th>
                            <th scope="col" class="w-28">Entry</th>
                            <th scope="col">Workplace</th>
                            <th scope="col" class="w-28">Status</th>
                            <th scope="col" class="w-11">
                                <span class="sr-only">Details</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        v-for="day in days"
                        :key="day.date"
                        class="max-sm:block"
                    >
                        <tr class="max-sm:block">
                            <th
                                scope="rowgroup"
                                colspan="5"
                                class="border-y bg-muted/60 px-2 py-3 text-sm font-semibold max-sm:block"
                            >
                                <time :datetime="day.date">{{
                                    formatDate(day.date)
                                }}</time>
                            </th>
                        </tr>
                        <template
                            v-for="record in day.entries"
                            :key="record.id"
                        >
                            <tr
                                class="cursor-pointer border-b focus-within:bg-accent/50 hover:bg-accent/50 max-sm:grid max-sm:grid-cols-[1fr_auto_2.75rem] max-sm:items-center max-sm:gap-x-2 max-sm:py-3 sm:[&>td]:py-4"
                                :class="{
                                    'bg-primary/5': expanded === record.id,
                                }"
                                @click="toggle(record.id)"
                            >
                                <td
                                    class="text-base font-semibold whitespace-nowrap"
                                    :class="{
                                        'line-through': record.voided_at,
                                    }"
                                >
                                    {{ formatTime(record.effective_at) }}
                                </td>
                                <td>
                                    <span
                                        class="flex items-center gap-1 text-base font-medium whitespace-nowrap"
                                    >
                                        <ArrowDownLeft
                                            v-if="record.type === 'time_in'"
                                            class="size-4 text-emerald-600 dark:text-emerald-400"
                                        />
                                        <ArrowUpRight
                                            v-else
                                            class="size-4 text-sky-600 dark:text-sky-400"
                                        />
                                        {{
                                            record.type === 'time_in'
                                                ? 'Time-in'
                                                : 'Time-out'
                                        }}
                                    </span>
                                </td>
                                <td
                                    class="pr-3 wrap-anywhere max-sm:col-start-1 max-sm:row-start-2 max-sm:text-muted-foreground"
                                >
                                    {{ record.workplace?.name }}
                                </td>
                                <td
                                    class="max-sm:col-start-2 max-sm:row-start-2"
                                >
                                    <span
                                        v-if="record.voided_at"
                                        class="text-destructive"
                                        >Voided</span
                                    >
                                    <template v-else>
                                        <span
                                            v-if="
                                                record.source === 'correction'
                                            "
                                            class="block font-medium text-primary"
                                            >Corrected</span
                                        >
                                        <span
                                            v-else-if="record.is_adjusted"
                                            class="block font-medium text-primary"
                                            >Adjusted</span
                                        >
                                        <span
                                            v-else-if="
                                                !record.missing_time_out &&
                                                !openRequest(record)
                                            "
                                            class="text-muted-foreground"
                                            >Recorded</span
                                        >
                                        <span
                                            v-if="record.missing_time_out"
                                            class="block font-medium text-amber-800 dark:text-amber-300"
                                            >Missing out</span
                                        >
                                        <span
                                            v-if="openRequest(record)"
                                            class="block text-muted-foreground first-letter:uppercase"
                                            >{{
                                                record.latest_correction_status ===
                                                'pending'
                                                    ? 'Awaiting review'
                                                    : record.latest_correction_status
                                            }}</span
                                        >
                                    </template>
                                </td>
                                <td
                                    class="max-sm:col-start-3 max-sm:row-span-2 max-sm:row-start-1"
                                >
                                    <button
                                        type="button"
                                        class="-my-2 inline-flex min-h-11 w-full items-center justify-center rounded focus-visible:ring-2"
                                        :aria-label="
                                            'Details for ' +
                                            record.transaction_number
                                        "
                                        :aria-expanded="expanded === record.id"
                                        @click.stop="toggle(record.id)"
                                    >
                                        <ChevronDown
                                            class="size-4 transition-transform"
                                            :class="{
                                                'rotate-180':
                                                    expanded === record.id,
                                            }"
                                        />
                                    </button>
                                </td>
                            </tr>
                            <tr
                                v-if="expanded === record.id"
                                class="border-b bg-muted/20 max-sm:block"
                            >
                                <td colspan="5" class="px-2 py-4 max-sm:block">
                                    <dl
                                        class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-sm wrap-anywhere [&_dt]:text-muted-foreground"
                                    >
                                        <dt>Transaction</dt>
                                        <dd class="font-mono">
                                            {{ record.transaction_number }}
                                        </dd>
                                        <dt>Workplace</dt>
                                        <dd>
                                            {{
                                                record.workplace?.name ??
                                                'Unavailable'
                                            }}
                                        </dd>
                                        <dt>Server time</dt>
                                        <dd>
                                            {{
                                                formatDateTime(
                                                    record.recorded_at,
                                                )
                                            }}
                                        </dd>
                                        <dt v-if="record.is_adjusted">
                                            DTR time
                                        </dt>
                                        <dd v-if="record.is_adjusted">
                                            {{
                                                formatDateTime(
                                                    record.effective_at,
                                                )
                                            }}
                                        </dd>
                                        <template
                                            v-if="
                                                record.latest_correction_status
                                            "
                                            ><dt>Correction</dt>
                                            <dd>
                                                <RequestStatusBadge
                                                    :status="
                                                        record.latest_correction_status
                                                    "
                                                /></dd
                                        ></template>
                                    </dl>
                                    <p
                                        v-if="record.source === 'correction'"
                                        class="mt-2 text-sm text-muted-foreground"
                                    >
                                        Added by approved correction
                                    </p>
                                    <Link
                                        v-if="
                                            !record.voided_at &&
                                            !openRequest(record)
                                        "
                                        :href="
                                            corrections({
                                                query: {
                                                    record: record.id,
                                                    type: record.missing_time_out
                                                        ? 'missing_time_out'
                                                        : undefined,
                                                },
                                            })
                                        "
                                        class="mt-1 inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-4"
                                    >
                                        {{
                                            record.missing_time_out
                                                ? 'Request missing time-out'
                                                : 'Request a correction'
                                        }}
                                    </Link>
                                    <Link
                                        v-else-if="!record.voided_at"
                                        :href="corrections()"
                                        class="mt-1 inline-flex min-h-11 items-center text-sm text-primary underline"
                                        >View correction requests</Link
                                    >
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </template>
        </section>
        <PaginationLinks
            v-if="!busy && !error"
            :links="records.meta.links"
            :from="records.meta.from"
            :to="records.meta.to"
            :total="records.meta.total"
        />
    </div>
</template>
