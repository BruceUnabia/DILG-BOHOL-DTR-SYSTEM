<script setup lang="ts">
import { Head, Link, useForm, usePoll } from '@inertiajs/vue3';
import { Check, ChevronRight, Inbox, KeyRound, X } from '@lucide/vue';
import { ref } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequesterAvatar from '@/components/dtr/RequesterAvatar.vue';
import StatusBadge, { type BadgeTone } from '@/components/dtr/StatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDateTime } from '@/lib/dtr';
import { index, review, show } from '@/routes/admin/access-codes';
import type { Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Access codes', href: index() }] },
});

const tones = {
    pending: 'yellow',
    approved: 'green',
    used: 'blue',
    rejected: 'red',
    expired: 'gray',
    revoked: 'red',
} satisfies Record<string, BadgeTone>;

type Ticket = {
    id: number;
    employee: string;
    avatar: string | null;
    employee_code: string;
    workplace: string;
    reason: string;
    created_at: string;
    status: keyof typeof tones;
    reviewer: string | null;
    reviewed_at: string | null;
    notes: string | null;
    code_id: number | null;
};

const props = defineProps<{
    requests: Paginated<Ticket>;
    history: boolean;
    workplace: number | null;
    pendingCount: number;
    validHours: number;
}>();

const selected = ref<Ticket | null>(null);
const form = useForm({ decision: '', notes: '', workplace: props.workplace });
usePoll(20000, { only: ['requests', 'pendingCount'] });

function choose(ticket: Ticket, decision: 'approve' | 'reject'): void {
    form.reset();
    form.clearErrors();
    form.decision = decision;
    selected.value = ticket;
}

function submit(): void {
    if (!selected.value) return;
    form.post(review.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null;
        },
    });
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-5 p-4 md:p-6">
        <Head title="Access code requests" />
        <header class="space-y-1">
            <h1 class="text-2xl font-semibold tracking-tight">
                Access code requests
            </h1>
            <p class="text-sm text-muted-foreground">
                Each approval unlocks one attendance entry for the requester.
                Unused codes expire after {{ validHours }} hours.
            </p>
        </header>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav
                aria-label="Request status"
                class="inline-flex rounded-lg border bg-card p-1 text-sm font-medium"
            >
                <Link
                    v-for="tab in [
                        { title: 'Pending', history: false },
                        { title: 'History', history: true },
                    ]"
                    :key="tab.title"
                    :href="
                        index({
                            query: {
                                workplace,
                                history: tab.history ? 1 : null,
                            },
                        })
                    "
                    :aria-current="history === tab.history ? 'page' : undefined"
                    class="flex min-h-9 items-center gap-2 rounded-md px-3 text-muted-foreground hover:bg-muted aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
                >
                    {{ tab.title }}
                    <span
                        v-if="!tab.history"
                        class="rounded bg-current/10 px-1.5 text-xs tabular-nums"
                        >{{ pendingCount }}</span
                    >
                </Link>
            </nav>
            <Link
                v-if="workplace"
                :href="index({ query: { history: history ? 1 : null } })"
                class="text-sm font-medium text-primary underline"
                >Show all workplaces</Link
            >
        </div>
        <section class="divide-y overflow-hidden rounded-xl border bg-card">
            <div
                v-if="!requests.data.length"
                class="grid justify-items-center gap-2 px-4 py-12 text-center"
            >
                <Inbox class="size-7 text-muted-foreground" />
                <h2 class="font-semibold">
                    {{
                        history ? 'No reviewed requests' : 'No requests waiting'
                    }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        history
                            ? 'Decisions and code status will appear here.'
                            : 'New requests appear here automatically.'
                    }}
                </p>
            </div>
            <article
                v-for="ticket in requests.data"
                :key="ticket.id"
                class="grid items-center gap-3 p-4 text-sm wrap-anywhere sm:p-5 xl:grid-cols-[minmax(12rem,1fr)_minmax(15rem,1.4fr)_auto] xl:gap-6"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <RequesterAvatar
                        :name="ticket.employee"
                        :src="ticket.avatar"
                    />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold">{{ ticket.employee }}</h2>
                            <StatusBadge
                                v-if="history"
                                class="capitalize"
                                :tone="tones[ticket.status]"
                                :label="ticket.status"
                            />
                        </div>
                        <p class="text-muted-foreground">
                            {{ ticket.employee_code }} · {{ ticket.workplace }}
                        </p>
                    </div>
                </div>
                <div class="space-y-1">
                    <p class="text-xs text-muted-foreground">
                        #{{ ticket.id }} ·
                        {{ formatDateTime(ticket.created_at) }}
                    </p>
                    <p>{{ ticket.reason }}</p>
                    <p v-if="history" class="text-xs text-muted-foreground">
                        {{ ticket.reviewer }} ·
                        {{ formatDateTime(ticket.reviewed_at) }}
                    </p>
                    <p v-if="ticket.notes" class="text-muted-foreground">
                        {{ ticket.notes }}
                    </p>
                </div>
                <div v-if="!history" class="flex flex-wrap gap-2">
                    <Button variant="outline" @click="choose(ticket, 'reject')"
                        ><X /> Reject</Button
                    >
                    <Button @click="choose(ticket, 'approve')"
                        ><Check /> Approve</Button
                    >
                </div>
                <Button
                    v-else-if="ticket.code_id"
                    as-child
                    variant="outline"
                    class="w-fit"
                >
                    <Link :href="show(ticket.code_id)"
                        >Code details <ChevronRight
                    /></Link>
                </Button>
            </article>
        </section>
        <PaginationLinks
            v-if="requests.last_page > 1"
            :links="requests.links"
            :from="requests.from"
            :to="requests.to"
            :total="requests.total"
        />
        <Dialog
            :open="!!selected"
            @update:open="
                (open) => {
                    if (!open) selected = null;
                }
            "
        >
            <DialogContent
                v-if="selected"
                class="max-h-[90dvh] overflow-y-auto"
            >
                <DialogHeader>
                    <RequesterAvatar
                        :name="selected.employee"
                        :src="selected.avatar"
                        large
                    />
                    <DialogTitle
                        >{{
                            form.decision === 'approve' ? 'Approve' : 'Reject'
                        }}
                        request #{{ selected.id }}?</DialogTitle
                    >
                    <DialogDescription
                        >{{ selected.employee }} ·
                        {{ selected.workplace }}</DialogDescription
                    >
                </DialogHeader>
                <p class="rounded-lg bg-muted p-3 text-sm wrap-anywhere">
                    {{ selected.reason }}
                </p>
                <form class="grid gap-4" @submit.prevent="submit">
                    <label class="grid gap-1.5 text-sm font-medium"
                        >Note to employee (optional)
                        <textarea
                            v-model="form.notes"
                            maxlength="255"
                            rows="3"
                            class="rounded-md border p-2 font-normal"
                        ></textarea>
                    </label>
                    <InputError
                        :message="form.errors.notes || form.errors.decision"
                    />
                    <div class="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="selected = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="form.processing"
                            :variant="
                                form.decision === 'approve'
                                    ? 'default'
                                    : 'destructive'
                            "
                        >
                            <KeyRound v-if="form.decision === 'approve'" />{{
                                form.decision === 'approve'
                                    ? 'Issue one-time code'
                                    : 'Reject request'
                            }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
