<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatShortDate } from '@/lib/dtr';
import { store } from '@/routes/outside-work';
import type { RequestStatus } from '@/types/dtr';

defineProps<{
    records: {
        id: number;
        activity_name: string;
        reason: string;
        work_date: string;
        start_time: string;
        end_time: string;
        location: string;
        remarks: string | null;
        status: RequestStatus;
        review_notes: string | null;
    }[];
    today: string;
}>();

const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';
</script>

<template>
    <Head title="Outside work" />

    <div class="space-y-4">
        <div>
            <h1 class="text-lg font-semibold">Outside Work (OW)</h1>
            <p class="text-sm text-muted-foreground">
                Log official work done away from the workplace.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            reset-on-success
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
            <div class="grid grid-cols-3 gap-2">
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
                <div class="grid gap-1.5">
                    <Label for="start_time">Start</Label>
                    <Input
                        id="start_time"
                        name="start_time"
                        type="time"
                        required
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="end_time">End</Label>
                    <Input id="end_time" name="end_time" type="time" required />
                </div>
            </div>
            <InputError
                :message="
                    errors.work_date || errors.start_time || errors.end_time
                "
            />
            <div class="grid gap-1.5">
                <Label for="location">Location</Label>
                <Input id="location" name="location" required />
                <InputError :message="errors.location" />
            </div>
            <div class="grid gap-1.5">
                <Label for="remarks"
                    >Remarks
                    <span class="text-muted-foreground">(optional)</span></Label
                >
                <textarea id="remarks" name="remarks" :class="textareaClass" />
                <InputError :message="errors.remarks" />
            </div>
            <Button type="submit" class="h-11 w-full" :disabled="processing"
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
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-medium">{{ record.activity_name }}</p>
                        <RequestStatusBadge :status="record.status" />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ formatShortDate(record.work_date) }} ·
                        {{ record.start_time }}–{{ record.end_time }} ·
                        {{ record.location }}
                    </p>
                    <p v-if="record.review_notes" class="text-xs">
                        Note: {{ record.review_notes }}
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
