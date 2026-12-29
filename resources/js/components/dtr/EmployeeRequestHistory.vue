<script setup lang="ts" generic="T extends PersonalRequest">
import { Form, Head, Link } from '@inertiajs/vue3';
import { useOnline, useEventListener } from '@vueuse/core';
import { Check, ClipboardList, MessageSquareText, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import RequestStatusBadge from '@/components/dtr/RequestStatusBadge.vue';
import RequestTable from '@/components/dtr/RequestTable.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatDateTime, formatShortDate } from '@/lib/dtr';
import { useDialogViewport } from '@/composables/useDialogViewport';
import type { Paginated, PersonalRequest, RequestFilters } from '@/types/dtr';

const props = defineProps<{
    title: string;
    corrections?: boolean;
    url: string;
    submitUrl: string;
    filters: RequestFilters;
    items: T[];
    pagination: Pick<Paginated<unknown>, 'from' | 'to' | 'total' | 'links'>;
    prefill?: boolean;
}>();
const emit = defineEmits<{ reset: [] }>();
const online = useOnline();
const creating = ref(!!props.prefill);
const formViewport = useDialogViewport(creating);
const saving = ref(false);
const interrupted = ref(false);
const requestForm = ref<{ isDirty: boolean } | null>(null);
const confirmingDiscard = ref(false);
const dirty = computed(() => creating.value && !!requestForm.value?.isDirty);

useEventListener('beforeunload', (event) => {
    if (!dirty.value) return;
    event.preventDefault();
    event.returnValue = true;
});

const navigation =
    typeof window === 'undefined'
        ? undefined
        : (window as Window & { navigation?: EventTarget }).navigation;
if (navigation) {
    useEventListener(
        navigation,
        'navigate',
        (event: Event & { navigationType?: string }) => {
            if (
                dirty.value &&
                event.navigationType === 'traverse' &&
                event.cancelable
            ) {
                event.preventDefault();
                setCreating(false);
            }
        },
    );
}

function finishCreating() {
    confirmingDiscard.value = false;
    creating.value = false;
    interrupted.value = false;
    emit('reset');
}
const selected = ref(Number(props.filters.request_id) || null);
const detail = computed(() =>
    props.items.find((item) => item.id === selected.value),
);

function dates(item: PersonalRequest) {
    const start = formatShortDate(item.work_date);
    return item.work_end_date && item.work_end_date !== item.work_date
        ? start + ' – ' + formatShortDate(item.work_end_date)
        : start;
}

function setCreating(value: boolean) {
    if (saving.value) return;
    if (!value) {
        if (dirty.value) confirmingDiscard.value = true;
        else finishCreating();
        return;
    }
    creating.value = true;
    interrupted.value = false;
}

function failed() {
    interrupted.value = true;
    return false;
}
</script>

<template>
    <div class="min-w-0 space-y-5">
        <Head :title="title" />
        <header
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <h1 class="text-xl font-semibold tracking-tight lg:text-2xl">
                {{ title }}
            </h1>
            <Dialog :open="creating" @update:open="setCreating">
                <DialogTrigger as-child>
                    <Button class="min-h-11"
                        ><Plus aria-hidden="true" /> New request</Button
                    >
                </DialogTrigger>
                <DialogContent
                    :style="formViewport"
                    :show-close-button="false"
                    class="flex h-dvh max-h-none max-w-full flex-col gap-0 overflow-hidden rounded-none border-0 bg-card p-0 sm:h-auto sm:max-h-[92dvh] sm:max-w-xl sm:rounded-xl sm:border"
                >
                    <header
                        class="flex items-start justify-between gap-2 border-b p-4 sm:px-6"
                    >
                        <div>
                            <DialogTitle class="text-xl">{{
                                corrections
                                    ? 'New correction request'
                                    : 'New Official Business request'
                            }}</DialogTitle>
                            <DialogDescription
                                class="mt-1"
                                :class="{ 'sr-only': formViewport }"
                                >{{
                                    corrections
                                        ? 'Your original attendance record stays in your history.'
                                        : 'Record official work away from your workplace.'
                                }}</DialogDescription
                            >
                        </div>
                        <Button
                            variant="ghost"
                            class="size-11"
                            aria-label="Close"
                            :disabled="saving"
                            @click="setCreating(false)"
                            ><X
                        /></Button>
                    </header>
                    <Form
                        ref="requestForm"
                        :action="submitUrl"
                        method="post"
                        :error-bag="corrections ? undefined : 'ob-submit'"
                        class="flex min-h-0 flex-1 flex-col"
                        :options="{ preserveScroll: true }"
                        :on-before="() => !saving && online"
                        @start="
                            saving = true;
                            interrupted = false;
                        "
                        @finish="saving = false"
                        @success="
                            saving = false;
                            finishCreating();
                        "
                        :on-network-error="failed"
                        :on-http-exception="failed"
                        v-slot="{ errors, processing }"
                    >
                        <div
                            class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-4 sm:p-6 [&_input:not([type=checkbox])]:min-h-11"
                        >
                            <slot name="form" :errors="errors" />
                        </div>
                        <footer
                            class="shrink-0 space-y-2 border-t p-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-6"
                        >
                            <p v-if="!online" role="status" class="text-sm">
                                You’re offline. Keep this form open until you
                                reconnect.
                            </p>
                            <p
                                v-else-if="interrupted"
                                role="alert"
                                class="text-sm text-destructive"
                            >
                                Submission could not be confirmed. Check your
                                history before retrying.
                            </p>
                            <p
                                v-else-if="Object.keys(errors).length"
                                role="alert"
                                class="text-sm text-destructive"
                            >
                                {{ Object.values(errors)[0] }}
                            </p>
                            <Button
                                type="submit"
                                class="h-11 w-full"
                                :disabled="processing || saving || !online"
                                >{{
                                    processing
                                        ? 'Submitting…'
                                        : 'Submit request'
                                }}</Button
                            >
                        </footer>
                    </Form>
                    <Dialog v-model:open="confirmingDiscard">
                        <DialogContent
                            :show-close-button="false"
                            class="max-w-[calc(100%-2rem)] sm:max-w-sm"
                        >
                            <DialogTitle>Discard this request?</DialogTitle>
                            <DialogDescription
                                >Your unsaved changes will be
                                lost.</DialogDescription
                            >
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <Button
                                    class="min-h-11"
                                    @click="confirmingDiscard = false"
                                    >Continue editing</Button
                                >
                                <Button
                                    class="min-h-11"
                                    variant="destructive"
                                    @click="finishCreating"
                                    >Discard request</Button
                                >
                            </div>
                        </DialogContent>
                    </Dialog>
                </DialogContent>
            </Dialog>
        </header>
        <Link
            v-if="filters.request_id || filters.recent"
            :href="url"
            class="inline-flex min-h-11 items-center text-sm font-medium underline"
            ><span v-if="filters.recent"
                >Reviewed in the last 7 days &middot;&nbsp;</span
            >Show all requests</Link
        >
        <RequestTable
            :url="url"
            :filters="filters"
            :corrections="corrections"
            :pagination="pagination"
        >
            <template #empty="{ message }">
                <div
                    v-if="message === 'No requests yet.' && !filters.request_id"
                    class="grid justify-items-center gap-2"
                >
                    <ClipboardList class="mb-1 size-7" aria-hidden="true" />
                    <p class="font-semibold text-foreground">
                        {{
                            corrections
                                ? 'No correction requests yet'
                                : 'No Official Business requests yet'
                        }}
                    </p>
                    <p>
                        Use New request to submit one and track its status here.
                    </p>
                </div>
                <span v-else>{{ message }}</span>
            </template>
            <tr v-for="item in items" :key="item.id">
                <th scope="row" class="font-medium tabular-nums">
                    {{ dates(item) }}
                    <span
                        v-if="item.period"
                        class="block text-xs text-muted-foreground"
                        >{{ item.period }}</span
                    >
                </th>
                <td>
                    <p class="font-semibold">
                        {{ item.type_label ?? item.activity_name }}
                    </p>
                    <p
                        v-if="item.location"
                        class="text-xs text-muted-foreground"
                    >
                        {{ item.location }}
                    </p>
                </td>
                <td class="text-muted-foreground">
                    <span class="lg:sr-only">Filed </span
                    >{{ formatShortDate(item.created_at) }}
                </td>
                <td>
                    <RequestStatusBadge :status="item.status" />
                    <p
                        v-if="item.review_stage"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ item.review_stage }}
                    </p>
                </td>
                <td>
                    <Button
                        variant="outline"
                        class="min-h-11 min-w-20"
                        :aria-label="
                            'View ' +
                            (item.type_label ?? item.activity_name) +
                            ' for ' +
                            dates(item)
                        "
                        @click="selected = item.id"
                        >View</Button
                    >
                </td>
            </tr>
        </RequestTable>
        <Dialog :open="!!detail" @update:open="!$event && (selected = null)">
            <DialogContent
                v-if="detail"
                class="flex max-h-[88dvh] max-w-[calc(100%-1.5rem)] flex-col gap-0 overflow-hidden rounded-xl bg-card p-0 text-sm sm:max-h-[92dvh] sm:max-w-xl [&_[data-slot=dialog-close]]:top-2 [&_[data-slot=dialog-close]]:right-2 [&_[data-slot=dialog-close]]:grid [&_[data-slot=dialog-close]]:size-11 [&_[data-slot=dialog-close]]:place-items-center"
            >
                <header class="shrink-0 border-b p-4 pr-14 sm:pl-6">
                    <DialogTitle class="text-xl">{{
                        detail.type_label ?? 'Official Business'
                    }}</DialogTitle>
                    <DialogDescription class="mt-1"
                        >Request #{{ detail.id }} ·
                        {{ dates(detail) }}</DialogDescription
                    >
                </header>
                <div
                    class="min-h-0 space-y-5 overflow-y-auto overscroll-contain p-4 wrap-anywhere sm:p-6"
                >
                    <div class="space-y-3 rounded-lg border p-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h3 class="font-semibold">Approval progress</h3>
                            <RequestStatusBadge :status="detail.status" />
                        </div>
                        <ul class="space-y-2">
                            <li class="flex items-center gap-2">
                                <Check
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />Submitted
                                {{ formatDateTime(detail.created_at) }}
                            </li>
                            <li
                                v-if="detail.endorsed_at"
                                class="flex items-center gap-2"
                            >
                                <Check
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />Endorsed
                                {{ formatDateTime(detail.endorsed_at) }}
                            </li>
                            <li
                                v-if="detail.review_stage"
                                class="font-semibold"
                            >
                                {{ detail.review_stage }}
                            </li>
                            <li
                                v-if="detail.reviewed_at"
                                class="text-muted-foreground"
                            >
                                {{
                                    detail.review_stage
                                        ? 'Returned'
                                        : 'Reviewed'
                                }}
                                {{ formatDateTime(detail.reviewed_at) }}
                            </li>
                        </ul>
                    </div>
                    <section v-if="detail.status === 'rejected'">
                        <h3 class="mb-1 font-semibold">Reason for rejection</h3>
                        <p class="whitespace-pre-wrap">
                            {{
                                detail.rejection_reason ||
                                'No reason was recorded.'
                            }}
                        </p>
                    </section>
                    <slot name="details" :item="detail" />
                    <section
                        v-if="detail.reason"
                        class="space-y-2 rounded-lg bg-muted p-4"
                    >
                        <h3 class="flex items-center gap-2 font-semibold">
                            <MessageSquareText
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            Reason
                        </h3>
                        <p class="leading-relaxed whitespace-pre-wrap">
                            {{ detail.reason }}
                        </p>
                    </section>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
