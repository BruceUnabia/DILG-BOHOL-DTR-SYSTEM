<script setup lang="ts">
import EmployeeRequestHistory from '@/components/dtr/EmployeeRequestHistory.vue';
import type { RequestFilters as HistoryFilters } from '@/types/dtr';
import type { Paginated } from '@/types/dtr';
import { Form } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

import { index, store } from '@/routes/outside-work';
import { download, replace } from '@/routes/outside-work/attachments';
import type { OfficialBusinessStatus } from '@/types/dtr';

defineProps<{
    filters: HistoryFilters;
    periods: { value: string; label: string }[];
    records: Paginated<{
        id: number;
        activity_name: string;
        reason: string;
        review_stage: string | null;
        reviewed_at: string | null;
        endorsed_at: string | null;
        rejection_reason: string | null;
        created_at: string | null;
        work_date: string;
        work_end_date: string | null;
        period: string;
        location: string;
        status: OfficialBusinessStatus;
        awaiting_hr: boolean;
        can_update_files: boolean;
        attachments: { id: number; name: string; size: number }[];
        attachment_version: string;
    }>;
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
    <EmployeeRequestHistory
        title="Official Business"
        :url="index.url()"
        :submit-url="store.url({ mergeQuery: {} })"
        :filters="filters"
        :items="records.data"
        :pagination="records"
    >
        <template #form="{ errors }">
            <div class="grid gap-1.5">
                <Label for="activity_name">Activity and location</Label>
                <Input
                    id="activity_name"
                    aria-describedby="activity_name-error"
                    :aria-invalid="!!errors.activity_name"
                    name="activity_name"
                    required
                    placeholder="Meeting at City Hall"
                />
                <InputError
                    id="activity_name-error"
                    :message="errors.activity_name"
                />
            </div>
            <div class="grid gap-3 min-[400px]:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="work_date">Start date</Label>
                    <Input
                        id="work_date"
                        aria-describedby="work_date-error"
                        :aria-invalid="!!errors.work_date"
                        name="work_date"
                        type="date"
                        :default-value="today"
                        required
                    /><InputError
                        id="work_date-error"
                        :message="errors.work_date"
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="work_end_date">End date (optional)</Label>
                    <Input
                        id="work_end_date"
                        aria-describedby="work_end_date-error"
                        :aria-invalid="!!errors.work_end_date"
                        name="work_end_date"
                        type="date"
                    /><InputError
                        id="work_end_date-error"
                        :message="errors.work_end_date"
                    />
                </div>
                <label class="grid gap-1.5 text-sm min-[400px]:col-span-2">
                    Period
                    <select
                        id="period"
                        aria-describedby="period-error"
                        :aria-invalid="!!errors.period"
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
                        </option></select
                    ><InputError id="period-error" :message="errors.period" />
                </label>
            </div>

            <div class="grid gap-1.5">
                <Label for="ob-attachments">Supporting files (optional)</Label>
                <input
                    class="block w-full rounded-md border px-2 py-1 text-sm"
                    id="ob-attachments"
                    :aria-invalid="!!attachmentError(errors)"
                    aria-describedby="ob-attachment-help ob-files-error"
                    type="file"
                    name="attachments[]"
                    :accept="supportedFiles"
                    multiple
                />
                <p
                    id="ob-attachment-help"
                    class="text-xs text-muted-foreground"
                >
                    Up to 3 PDF, JPG, PNG, DOCX, or XLSX files, 5 MB each.
                </p>
                <InputError
                    id="ob-files-error"
                    :message="attachmentError(errors)"
                />
            </div>
        </template>
        <template #details="{ item: record }">
            <section class="space-y-1">
                <h3 class="text-base font-semibold">
                    {{ record.activity_name }}
                </h3>
                <p v-if="record.location">{{ record.location }}</p>
                <p class="text-muted-foreground">{{ record.period }}</p>
            </section>
            <section class="space-y-2">
                <h3 class="font-semibold">Supporting files</h3>
                <p
                    v-if="!record.attachments.length"
                    class="text-muted-foreground"
                >
                    No files attached.
                </p>
                <ul
                    v-if="record.attachments.length"
                    class="flex flex-wrap gap-x-3 gap-y-1 text-sm"
                >
                    <li
                        v-for="file in record.attachments"
                        :key="file.id"
                        class="min-w-0"
                    >
                        <a
                            class="inline-flex min-h-11 items-center wrap-anywhere text-primary underline underline-offset-4"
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
                <details v-if="record.can_update_files" class="mt-2 text-sm">
                    <summary class="min-h-11 cursor-pointer py-3 font-medium">
                        Update supporting files
                    </summary>
                    <Form
                        :action="replace(record.id, { mergeQuery: {} })"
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
                        <Button type="submit" size="sm" :disabled="processing"
                            >Save files</Button
                        >
                    </Form>
                </details>
            </section>
        </template>
    </EmployeeRequestHistory>
</template>
