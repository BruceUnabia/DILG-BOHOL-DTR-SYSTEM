<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import DailyTimeRecordTable from '@/components/dtr/DailyTimeRecordTable.vue';
import DailyTimeRecordActions from '@/components/dtr/DailyTimeRecordActions.vue';
import { Input } from '@/components/ui/input';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { dailyTimeRecord, downloadDailyTimeRecord } from '@/routes/attendance';
import type { DailyTimeRecordDay } from '@/types/dtr';

const props = defineProps<{
    name: string;
    code: string;
    rows: DailyTimeRecordDay[];
    filters: { date_from: string; date_to: string };
    period: string;
    canDownload: boolean;
}>();
const start = ref(props.filters.date_from);
const end = ref(props.filters.date_to);
const { busy, error, retry, retryable } = useAutoFilters(
    dailyTimeRecord.url(),
    () => ({
        date_from: start.value,
        date_to: end.value,
    }),
    { requireDates: true, maxDays: 31 },
);
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="My Daily Time Record" />
        <header class="grid gap-4 lg:grid-cols-[1fr_auto] lg:items-center">
            <div class="space-y-1">
                <h1 class="text-xl font-semibold tracking-tight lg:text-2xl">
                    My Daily Time Record
                </h1>
                <p class="text-sm text-muted-foreground">
                    Review up to 31 days of attendance and approved Official
                    Business.
                </p>
            </div>
            <div class="grid gap-3 lg:w-96">
                <div class="grid gap-3 min-[420px]:grid-cols-2">
                    <label class="grid min-w-0 gap-1.5 text-sm">
                        Start date
                        <Input
                            name="date_from"
                            type="date"
                            class="min-h-11 min-w-0 bg-card"
                            v-model="start"
                            required
                        />
                    </label>
                    <label class="grid min-w-0 gap-1.5 text-sm">
                        End date
                        <Input
                            name="date_to"
                            type="date"
                            class="min-h-11 min-w-0 bg-card"
                            :min="start"
                            v-model="end"
                            required
                        />
                    </label>
                </div>
                <FilterFeedback
                    :busy="busy"
                    :error="error"
                    :retryable="retryable"
                    @retry="retry"
                />
            </div>
        </header>
        <template v-if="!busy && !error"
            ><section
                aria-labelledby="dtr-period"
                class="min-w-0 space-y-3 rounded-xl border bg-card p-3 sm:p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="dtr-period" class="font-semibold">
                            {{ period }}
                        </h2>
                        <p class="text-sm wrap-anywhere text-muted-foreground">
                            {{ name }} ({{ code }})
                        </p>
                    </div>
                    <DailyTimeRecordActions
                        v-if="
                            canDownload &&
                            !busy &&
                            !error &&
                            start === filters.date_from &&
                            end === filters.date_to
                        "
                        :name="name"
                        :download-url="
                            downloadDailyTimeRecord.url({ query: filters })
                        "
                        :print-url="
                            downloadDailyTimeRecord.url({
                                query: { ...filters, format: 'print' },
                            })
                        "
                    />
                </div>
                <DailyTimeRecordTable
                    :rows="rows"
                    :show-full-date="
                        filters.date_from.slice(0, 7) !==
                        filters.date_to.slice(0, 7)
                    "
                />
            </section>
        </template>
    </div>
</template>
