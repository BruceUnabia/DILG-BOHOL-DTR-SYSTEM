<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import { useDialogViewport } from '@/composables/useDialogViewport';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/dtr';
import type { FlashToast } from '@/types/ui';

type Decision = 'approve' | 'reject' | 'return';
const props = defineProps<{
    request: {
        id: number;
        created_at: string | null;
        can_review?: boolean;
        can_return?: boolean;
        review_stage?: string | null;
        reviewer?: string | null;
        reviewed_at?: string | null;
        review_notes?: string | null;
        rejection_reason?: string | null;
        endorser?: string | null;
        endorsed_at?: string | null;
        endorsement_notes?: string | null;
    };
    title: string;
    employee: string;
    code?: string;
    office?: string | null;
    workDate: string;
    url: string;
    approveLabel: string;
}>();

const open = ref(false);
const notes = ref('');
const rejecting = ref(false);
const rejectionReason = ref('');
const reasonField = ref<HTMLTextAreaElement>();

function toggleRejection() {
    error.value = '';
    rejecting.value = !rejecting.value;
    if (rejecting.value) {
        nextTick(() => reasonField.value?.focus());
    }
}
const saving = ref<Decision | null>(null);
const error = ref('');
const viewportStyle = useDialogViewport(open, '1.5rem');

function focusTitle(event: Event) {
    if (!(event.target instanceof HTMLElement)) return;
    const title = event.target.querySelector<HTMLElement>(
        '[data-slot="dialog-title"]',
    );
    if (title) {
        event.preventDefault();
        title.focus();
    }
}

function interrupted() {
    error.value =
        'Could not confirm the decision. Check your connection and try again.';
    return false;
}

function decide(decision: Decision) {
    if (saving.value || !props.request.can_review) return;
    if (decision === 'reject' && !rejectionReason.value.trim()) return;
    if (
        decision === 'return' &&
        (!props.request.can_return || !notes.value.trim())
    )
        return;
    saving.value = decision;
    error.value = '';
    router.post(
        props.url,
        {
            decision,
            notes: notes.value.trim() || null,
            rejection_reason:
                decision === 'reject'
                    ? rejectionReason.value.trim()
                    : undefined,
        },
        {
            preserveScroll: true,
            onFlash: (flash) => {
                const toast = flash.toast as FlashToast | undefined;
                if (toast?.type === 'error') error.value = toast.message;
            },
            onSuccess: () => {
                if (error.value && props.request.can_review) return;
                open.value = false;
                notes.value = '';
                rejecting.value = false;
                rejectionReason.value = '';
            },
            onError: (errors) => {
                error.value =
                    errors.rejection_reason ||
                    errors.notes ||
                    errors.decision ||
                    'Check your decision and try again.';
            },
            onHttpException: (response) => {
                if ([401, 419].includes(response.status)) {
                    error.value =
                        'Your session expired. Copy your notes before signing in again.';
                } else if ([403, 404].includes(response.status)) {
                    error.value =
                        'This request is no longer available to you. Refresh the list.';
                } else {
                    return interrupted();
                }
                return false;
            },
            onNetworkError: interrupted,
            onCancel: interrupted,
            onFinish: () => {
                saving.value = null;
            },
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="!saving && (open = $event)">
        <DialogTrigger as-child>
            <Button
                variant="outline"
                class="min-h-11 min-w-20 border-input bg-card"
                :aria-label="
                    (request.can_review ? 'Review ' : 'View ') +
                    title +
                    ' for ' +
                    employee +
                    ' on ' +
                    workDate
                "
            >
                {{ request.can_review ? 'Review' : 'View' }}
            </Button>
        </DialogTrigger>
        <DialogContent
            :style="viewportStyle"
            :show-close-button="false"
            @open-auto-focus="focusTitle"
            class="flex max-h-[88dvh] max-w-[calc(100%-1.5rem)] flex-col gap-0 overflow-hidden rounded-xl bg-card p-0 text-sm sm:max-h-[92dvh] sm:max-w-[620px]"
        >
            <header
                class="flex shrink-0 items-start justify-between gap-2 border-b py-3 pr-2 pl-4 sm:py-4 sm:pr-4 sm:pl-6"
            >
                <div>
                    <DialogTitle
                        tabindex="-1"
                        class="text-xl tracking-tight outline-none"
                        >{{ title }}</DialogTitle
                    >
                    <DialogDescription class="mt-1 text-xs sm:text-sm"
                        >Request #{{ request.id }} · Filed
                        {{
                            formatDateTime(request.created_at)
                        }}</DialogDescription
                    >
                </div>
                <Button
                    variant="ghost"
                    class="size-11"
                    aria-label="Close"
                    :disabled="!!saving"
                    @click="open = false"
                    ><X
                /></Button>
            </header>
            <div
                class="min-h-0 flex-auto space-y-5 overflow-y-auto overscroll-contain p-4 wrap-anywhere sm:p-6"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-base font-bold">{{ employee }}</p>
                        <p class="text-muted-foreground">
                            <template v-if="code">{{ code }} · </template
                            >{{ office ?? 'Unassigned' }}
                        </p>
                    </div>
                    <div class="grid gap-1 sm:justify-items-end">
                        <slot name="status" />
                        <p
                            v-if="request.review_stage"
                            class="text-xs text-muted-foreground"
                        >
                            {{ request.review_stage }}
                        </p>
                    </div>
                </div>
                <slot />
                <section v-if="request.rejection_reason">
                    <h3 class="font-semibold">Reason shared with employee</h3>
                    <p class="whitespace-pre-wrap">
                        {{ request.rejection_reason }}
                    </p>
                </section>
                <div
                    v-if="
                        request.endorser ||
                        request.reviewed_at ||
                        request.review_notes
                    "
                    class="space-y-3 rounded-lg bg-muted p-3"
                >
                    <div v-if="request.endorser">
                        <p class="font-semibold">
                            Endorsed by {{ request.endorser }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDateTime(request.endorsed_at) }}
                        </p>
                        <p
                            v-if="request.endorsement_notes"
                            class="mt-1 whitespace-pre-wrap"
                        >
                            {{ request.endorsement_notes }}
                        </p>
                    </div>
                    <div v-if="request.reviewed_at || request.review_notes">
                        <p class="font-semibold">
                            {{ request.review_stage ? 'Returned' : 'Reviewed' }}
                            by {{ request.reviewer ?? '—' }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDateTime(request.reviewed_at) }}
                        </p>
                        <p
                            v-if="request.review_notes"
                            class="mt-1 whitespace-pre-wrap"
                        >
                            {{ request.review_notes }}
                        </p>
                    </div>
                </div>
                <div v-if="request.can_review" class="grid gap-2">
                    <Label :for="'notes-' + request.id"
                        >Internal notes
                        <span class="font-normal text-muted-foreground">{{
                            request.can_return
                                ? 'Required to return'
                                : 'Optional'
                        }}</span>
                    </Label>
                    <textarea
                        :id="'notes-' + request.id"
                        v-model="notes"
                        maxlength="255"
                        rows="2"
                        :readonly="!!saving"
                        class="w-full resize-y rounded-lg border border-input bg-transparent px-3 py-2 text-base sm:text-sm"
                        placeholder="Add a note about your decision"
                    />
                    <template v-if="rejecting">
                        <Label :for="'reason-' + request.id" class="mt-2"
                            >Reason for rejection</Label
                        >
                        <p
                            :id="'reason-help-' + request.id"
                            class="text-xs text-muted-foreground"
                        >
                            Required. The employee will see this reason.
                        </p>
                        <textarea
                            ref="reasonField"
                            :id="'reason-' + request.id"
                            :aria-describedby="'reason-help-' + request.id"
                            v-model="rejectionReason"
                            maxlength="255"
                            required
                            rows="3"
                            :readonly="!!saving"
                            class="w-full resize-y rounded-lg border border-input bg-transparent px-3 py-2 text-base sm:text-sm"
                            placeholder="Explain why the request was rejected"
                        />
                    </template>
                </div>
            </div>
            <footer
                v-if="request.can_review"
                class="shrink-0 space-y-2 border-t p-3 pb-[max(.75rem,env(safe-area-inset-bottom))] sm:p-4 sm:px-6"
            >
                <p
                    v-if="error"
                    role="alert"
                    class="text-red-700 dark:text-red-300"
                >
                    {{ error }}
                </p>
                <div
                    class="flex flex-wrap justify-end gap-2"
                    :aria-busy="!!saving"
                >
                    <template v-if="rejecting">
                        <Button
                            variant="outline"
                            class="min-h-11"
                            :disabled="!!saving"
                            @click="toggleRejection"
                            >Cancel</Button
                        >
                        <Button
                            variant="destructive"
                            class="min-h-11"
                            :disabled="!!saving || !rejectionReason.trim()"
                            @click="decide('reject')"
                            >{{
                                saving ? 'Saving…' : 'Confirm rejection'
                            }}</Button
                        >
                    </template>
                    <template v-else>
                        <Button
                            v-if="request.can_return"
                            variant="outline"
                            class="mr-auto min-h-11 px-3"
                            :disabled="!!saving || !notes.trim()"
                            @click="decide('return')"
                        >
                            {{ saving === 'return' ? 'Saving…' : 'Return' }}
                        </Button>
                        <Button
                            variant="outline"
                            class="min-h-11 px-3 text-red-700 hover:bg-red-50 hover:text-red-800 dark:text-red-300"
                            :disabled="!!saving"
                            @click="toggleRejection"
                        >
                            Reject
                        </Button>
                        <Button
                            class="min-h-11 px-3"
                            :disabled="!!saving"
                            @click="decide('approve')"
                        >
                            {{
                                saving === 'approve' ? 'Saving…' : approveLabel
                            }}
                        </Button>
                    </template>
                </div>
            </footer>
        </DialogContent>
    </Dialog>
</template>
