<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { useOnline } from '@vueuse/core';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatShortDate } from '@/lib/dtr';
import { store } from '@/routes/outside-work';
import { download, replace } from '@/routes/outside-work/attachments';
import type { OfficialBusinessStatus } from '@/types/dtr';

const online = useOnline();

defineProps<{
    periods: { value: string; label: string }[];
    records: {
        id: number;
        activity_name: string;
        work_date: string;
        work_end_date: string | null;
        period: string;
        location: string;
        status: OfficialBusinessStatus;
        awaiting_hr: boolean;
        can_update_files: boolean;
        attachments: { id: number; name: string; size: number }[];
        attachment_version: string;
    }[];
    today: string;
}>();

const supportedFiles = '.pdf,.jpg,.jpeg,.png,.docx,.xlsx';

function attachmentError(errors: Record<string, string>): string | undefined {
    return Object.entries(errors).find(
        ([key]) =>
            key.startsWith('attachments') ||
            key.startsWith('keep_attachment_ids') ||
            key === 'attachment_version',
    )?.[1];
}
</script>

<template>
    <div
        class="grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:gap-6"
    >
        <Head title="Official Business" />
        <div class="space-y-1 lg:col-span-2">
            <h1 class="text-xl font-semibold tracking-tight lg:text-2xl">
                Official Business
            </h1>
            <p class="text-sm text-muted-foreground">
                Log official work done away from the workplace.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            reset-on-success
            error-bag="ob-submit"
            class="min-w-0 space-y-4 rounded-xl border bg-card p-4 sm:p-5 [&_input:not([type=checkbox])]:min-h-11"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-1.5">
                <Label for="activity_name">Activity and location</Label>
                <Input
                    id="activity_name"
                    name="activity_name"
                    required
                    placeholder="Meeting at City Hall"
                />
                <InputError :message="errors.activity_name" />
            </div>
            <div class="grid gap-3 min-[400px]:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="work_date">Start date</Label>
                    <Input
                        id="work_date"
                        name="work_date"
                        type="date"
                        :default-value="today"
                        required
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="work_end_date">End date (optional)</Label>
                    <Input
                        id="work_end_date"
                        name="work_end_date"
                        type="date"
                    />
                </div>
                <label class="grid gap-1.5 text-sm min-[400px]:col-span-2">
                    Period
                    <select
                        name="period"
                        class="h-11 w-full rounded-md border border-input px-2"
                        required
                    >
                        <option
                            v-for="period in periods"
                            :key="period.value"
                            :value="period.value"
                        >
                            {{ period.label }}
                        </option>
                    </select>
                </label>
            </div>
            <InputError
                :message="
                    errors.work_date || errors.work_end_date || errors.period
                "
            />
            <div class="grid gap-1.5">
                <Label for="ob-attachments">Supporting files (optional)</Label>
                <input
                    class="block w-full rounded-md border px-2 py-1 text-sm"
                    id="ob-attachments"
                    type="file"
                    name="attachments[]"
                    :accept="supportedFiles"
                    multiple
                />
                <p class="text-xs text-muted-foreground">
                    Up to 3 PDF, JPG, PNG, DOCX, or XLSX files, 5 MB each.
                </p>
                <InputError :message="attachmentError(errors)" />
            </div>
            <p
                v-if="!online"
                role="status"
                class="text-sm text-muted-foreground"
            >
                You're offline. Keep this page open and submit when you
                reconnect. Your request hasn't been sent.
            </p>
            <Button
                type="submit"
                class="h-11 w-full"
                :disabled="processing || !online"
                >Submit for review</Button
            >
        </Form>

        <section class="min-w-0 rounded-xl border bg-card wrap-anywhere">
            <h2
                class="border-b px-4 py-3 text-sm font-semibold sm:px-5 lg:text-base"
            >
                My submissions
            </h2>
            <p
                v-if="records.length === 0"
                class="px-4 py-6 text-center text-sm text-muted-foreground"
            >
                Nothing submitted yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="record in records"
                    :key="record.id"
                    class="space-y-1 px-4 py-3 sm:px-5 sm:py-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 wrap-anywhere"
                    >
                        <p class="font-medium">{{ record.activity_name }}</p>
                        <RequestStatusBadge :status="record.status" />
                    </div>
                    <p
                        v-if="record.awaiting_hr"
                        class="text-sm text-muted-foreground"
                    >
                        Sent to HR for final approval.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ formatShortDate(record.work_date) }}
                        <template
                            v-if="
                                record.work_end_date &&
                                record.work_end_date !== record.work_date
                            "
                        >
                            –
                            {{
                                formatShortDate(record.work_end_date)
                            }}</template
                        >
                        · {{ record.period
                        }}<template v-if="record.location">
                            · {{ record.location }}</template
                        >
                    </p>
                    <ul
                        v-if="record.attachments.length"
                        class="flex flex-wrap gap-x-3 gap-y-1 text-sm"
                    >
                        <li v-for="file in record.attachments" :key="file.id">
                            <a
                                class="break-all text-primary underline"
                                :href="
                                    download.url({
                                        outsideWork: record.id,
                                        attachment: file.id,
                                    })
                                "
                                >{{ file.name }}</a
                            >
                        </li>
                    </ul>
                    <details
                        v-if="record.can_update_files"
                        class="mt-2 text-sm"
                    >
                        <summary class="cursor-pointer font-medium">
                            Update supporting files
                        </summary>
                        <Form
                            :action="replace(record.id)"
                            :error-bag="'ob-files-' + record.id"
                            :key="record.attachment_version"
                            reset-on-success
                            class="mt-2 space-y-2"
                            #default="{ errors, processing }"
                        >
                            <input
                                type="hidden"
                                name="attachment_version"
                                :value="record.attachment_version"
                            />
                            <p
                                v-if="record.attachments.length"
                                class="text-muted-foreground"
                            >
                                Uncheck a file to remove it.
                            </p>
                            <label
                                v-for="file in record.attachments"
                                :key="file.id"
                                class="flex items-center gap-2 break-all"
                            >
                                <input
                                    type="checkbox"
                                    name="keep_attachment_ids[]"
                                    :value="file.id"
                                    checked
                                />
                                Keep {{ file.name }}
                            </label>
                            <Label :for="'ob-files-' + record.id"
                                >Add or replace files</Label
                            >
                            <input
                                class="block w-full rounded-md border px-2 py-1 text-sm"
                                :id="'ob-files-' + record.id"
                                name="attachments[]"
                                type="file"
                                :accept="supportedFiles"
                                multiple
                            />
                            <p class="text-xs text-muted-foreground">
                                Keep or upload up to 3 files total, 5 MB each.
                            </p>
                            <InputError :message="attachmentError(errors)" />
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="processing"
                                >Save files</Button
                            >
                        </Form>
                    </details>
                </li>
            </ul>
        </section>
    </div>
</template>
