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
import type { RequestStatus } from '@/types/dtr';

const online = useOnline();

defineProps<{
    records: {
        id: number;
        activity_name: string;
        reason: string;
        work_date: string;
        period: string;
        location: string;
        status: RequestStatus;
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

const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';
</script>

<template>
    <div class="space-y-4">
        <Head title="Official Business" />
        <div>
            <h1 class="text-lg font-semibold">Official Business (OB)</h1>
            <p class="text-sm text-muted-foreground">
                Log official work done away from the workplace.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            reset-on-success
            error-bag="ob-submit"
            class="space-y-3 rounded-xl border bg-card p-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-1.5">
                <Label for="activity_name">Activity or event</Label>
                <Input
                    id="activity_name"
                    name="activity_name"
                    required
                    placeholder="e.g. Client site visit"
                />
                <InputError :message="errors.activity_name" />
            </div>
            <div class="grid gap-1.5">
                <Label for="reason">Reason</Label>
                <textarea
                    id="reason"
                    name="reason"
                    required
                    :class="textareaClass"
                />
                <InputError :message="errors.reason" />
            </div>
            <div class="grid gap-3 min-[400px]:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="work_date">Date</Label>
                    <Input
                        id="work_date"
                        name="work_date"
                        type="date"
                        :default-value="today"
                        required
                    />
                </div>
                <label class="grid gap-1.5 text-sm">
                    Period
                    <select
                        name="period"
                        class="h-9 w-full rounded-md border border-input px-2"
                        required
                    >
                        <option value="whole_day">Whole day</option>
                        <option value="morning">Morning</option>
                        <option value="afternoon">Afternoon</option>
                    </select>
                </label>
            </div>
            <InputError :message="errors.work_date || errors.period" />
            <div class="grid gap-1.5">
                <Label for="location">Location</Label>
                <Input id="location" name="location" required />
                <InputError :message="errors.location" />
            </div>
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
                    Up to 3 PDF, JPG, PNG, DOCX, or XLSX files, 2 MB each.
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
                >Submit</Button
            >
        </Form>

        <section class="rounded-xl border bg-card">
            <h2 class="border-b px-4 py-3 text-sm font-semibold">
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
                    class="space-y-1 px-4 py-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 wrap-anywhere"
                    >
                        <p class="font-medium">{{ record.activity_name }}</p>
                        <RequestStatusBadge :status="record.status" />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ formatShortDate(record.work_date) }} ·
                        {{ record.period }} ·
                        {{ record.location }}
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
                        v-if="record.status === 'pending'"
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
                                Keep or upload up to 3 files total, 2 MB each.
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
