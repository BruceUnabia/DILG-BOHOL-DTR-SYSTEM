<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import DailyTimeRecordTable from '@/components/dtr/DailyTimeRecordTable.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dailyTimeRecord, downloadDailyTimeRecord } from '@/routes/attendance';
import type { DailyTimeRecordDay } from '@/types/dtr';

defineProps<{
    name: string;
    code: string;
    rows: DailyTimeRecordDay[];
    filters: { date_from: string; date_to: string };
    period: string;
}>();
</script>

<template>
    <Head title="My Daily Time Record" />
    <div class="min-w-0 space-y-4">
        <h1 class="text-xl font-semibold tracking-tight">
            My Daily Time Record
        </h1>
        <Form
            :action="dailyTimeRecord()"
            class="space-y-3 rounded-xl border bg-card p-4"
            #default="{ errors, processing }"
        >
            <div class="grid grid-cols-2 gap-3">
                <label class="grid min-w-0 gap-1.5 text-sm">
                    Start date
                    <Input
                        name="date_from"
                        type="date"
                        class="min-w-0"
                        :default-value="filters.date_from"
                        required
                    />
                    <InputError :message="errors.date_from" />
                </label>
                <label class="grid min-w-0 gap-1.5 text-sm">
                    End date
                    <Input
                        name="date_to"
                        type="date"
                        class="min-w-0"
                        :default-value="filters.date_to"
                        required
                    />
                    <InputError :message="errors.date_to" />
                </label>
            </div>
            <Button type="submit" :disabled="processing">Review DTR</Button>
        </Form>

        <section
            aria-labelledby="dtr-period"
            class="min-w-0 space-y-3 rounded-xl border bg-card p-4"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="dtr-period" class="font-semibold">{{ period }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ name }} ({{ code }})
                    </p>
                </div>
                <Button variant="outline" as-child>
                    <a :href="downloadDailyTimeRecord.url({ query: filters })"
                        >Download CSV</a
                    >
                </Button>
            </div>
            <DailyTimeRecordTable
                :rows="rows"
                :show-full-date="
                    filters.date_from.slice(0, 7) !==
                    filters.date_to.slice(0, 7)
                "
            />
        </section>
    </div>
</template>
