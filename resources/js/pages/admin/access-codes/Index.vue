<script setup lang="ts">
import EmployeeIdentity from '@/components/dtr/EmployeeIdentity.vue';
import { Head, Link, useForm, usePoll } from '@inertiajs/vue3';
import { Check, ChevronRight, KeyRound, X } from '@lucide/vue';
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

import { useListContext } from '@/composables/useListContext';
const { detailOptions, rememberPosition } = useListContext();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Access Codes', href: index() }] },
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
    assigned_office: string | null;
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

const expanded = ref<number | null>(null);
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
    if (!selected.value || form.processing) return;
    form.post(
        review.url(selected.value.id, {
            query: {
                page:
                    props.requests.current_page > 1
                        ? props.requests.current_page
                        : undefined,
            },
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = null;
                expanded.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4 p-4 md:p-6">
        <Head title="Access code requests" />
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Access code requests
                </h1>
                <p class="text-sm text-muted-foreground">
                    Each code allows one attendance entry and expires after
                    {{ validHours }} hours.
                </p>
            </div>
            <nav
                aria-label="Request status"
                class="inline-flex max-w-full rounded-lg border bg-card p-1 text-sm font-medium"
            >
                <Link
                    v-for="tab in [
                        { title: 'Needs my review', history: false },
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
                    class="flex min-h-11 items-center gap-2 rounded-md px-2 text-muted-foreground hover:bg-muted aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
                >
                    {{ tab.title }}
                    <span
                        v-if="!tab.history"
                        class="rounded bg-current/10 px-1.5 text-xs tabular-nums"
                        >{{ pendingCount }}</span
                    >
                </Link>
            </nav>
        </header>
        <Link
            v-if="workplace"
            :href="index({ query: { history: history ? 1 : null } })"
            class="text-sm font-medium text-primary underline"
            >Show all workplaces</Link
        >
        <div
            class="@container max-w-full overflow-x-auto rounded-xl border bg-card"
            role="region"
            aria-label="Access code requests"
            tabindex="0"
        >
            <table
                class="w-full text-left text-sm @max-[55rem]:block @min-[55rem]:table-fixed"
            >
                <caption class="sr-only">
                    Access code requests and review details
                </caption>
                <thead
                    class="border-b bg-muted/60 text-xs text-muted-foreground @max-[55rem]:sr-only"
                >
                    <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:font-semibold">
                        <th scope="col">Employee</th>
                        <th scope="col" class="w-[20%]">Requested site</th>
                        <th scope="col" class="w-40">Requested</th>
                        <th scope="col" class="w-40">Status</th>
                        <th scope="col" class="w-28">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y @max-[55rem]:block">
                    <tr v-if="!requests.data.length" class="@max-[55rem]:block">
                        <td
                            colspan="5"
                            class="p-8 text-center text-muted-foreground @max-[55rem]:block"
                        >
                            {{
                                history
                                    ? 'No reviewed requests.'
                                    : 'No requests waiting. New requests appear here automatically.'
                            }}
                        </td>
                    </tr>
                    <template v-for="ticket in requests.data" :key="ticket.id">
                        <tr
                            class="wrap-anywhere @max-[55rem]:grid @max-[55rem]:grid-cols-[minmax(0,1fr)_auto] @max-[55rem]:items-center @max-[55rem]:gap-2 @max-[55rem]:p-4 @min-[55rem]:[&>*]:px-4 @min-[55rem]:[&>*]:py-3"
                            :class="
                                expanded === ticket.id
                                    ? 'bg-secondary'
                                    : 'hover:bg-secondary/50'
                            "
                        >
                            <th
                                scope="row"
                                class="font-medium @max-[55rem]:col-span-2"
                            >
                                <div class="flex items-center gap-3">
                                    <RequesterAvatar
                                        :name="ticket.employee"
                                        :src="ticket.avatar"
                                    />
                                    <EmployeeIdentity
                                        :name="ticket.employee"
                                        :office="ticket.assigned_office"
                                    />
                                </div>
                            </th>
                            <td>
                                <span class="@min-[55rem]:hidden"
                                    >Requested site &middot; </span
                                >{{ ticket.workplace }}
                            </td>
                            <td
                                class="@max-[55rem]:col-start-1 @max-[55rem]:row-start-3 @max-[55rem]:text-muted-foreground"
                            >
                                <time :datetime="ticket.created_at">{{
                                    formatDateTime(ticket.created_at)
                                }}</time>
                            </td>
                            <td
                                class="@max-[55rem]:col-start-2 @max-[55rem]:row-start-2 @max-[55rem]:justify-self-end"
                            >
                                <StatusBadge
                                    class="capitalize"
                                    :tone="tones[ticket.status]"
                                    :label="
                                        ticket.status === 'pending'
                                            ? 'Awaiting review'
                                            : ticket.status
                                    "
                                />
                            </td>
                            <td class="@max-[55rem]:justify-self-end">
                                <Button
                                    variant="outline"
                                    class="min-h-11"
                                    :aria-expanded="expanded === ticket.id"
                                    :aria-controls="'details-' + ticket.id"
                                    @click="
                                        expanded =
                                            expanded === ticket.id
                                                ? null
                                                : ticket.id
                                    "
                                >
                                    {{
                                        expanded === ticket.id
                                            ? 'Hide'
                                            : history
                                              ? 'View'
                                              : 'Review'
                                    }}
                                    <span class="sr-only"
                                        >details for {{ ticket.employee }},
                                        request #{{ ticket.id }}</span
                                    >
                                </Button>
                            </td>
                        </tr>
                        <tr
                            v-show="expanded === ticket.id"
                            :id="'details-' + ticket.id"
                            class="@max-[55rem]:block"
                        >
                            <td
                                colspan="5"
                                class="bg-card p-4 wrap-anywhere @max-[55rem]:block"
                            >
                                <dl
                                    class="grid gap-x-5 gap-y-2 sm:grid-cols-[auto_1fr]"
                                >
                                    <dt class="text-muted-foreground">
                                        Request
                                    </dt>
                                    <dd>#{{ ticket.id }}</dd>
                                    <dt class="text-muted-foreground">
                                        Reason
                                    </dt>
                                    <dd>{{ ticket.reason }}</dd>
                                    <template v-if="history">
                                        <dt class="text-muted-foreground">
                                            Reviewed by
                                        </dt>
                                        <dd>
                                            {{ ticket.reviewer }} &middot;
                                            {{
                                                formatDateTime(
                                                    ticket.reviewed_at,
                                                )
                                            }}
                                        </dd>
                                    </template>
                                    <template v-if="ticket.notes">
                                        <dt class="text-muted-foreground">
                                            Note to employee
                                        </dt>
                                        <dd>{{ ticket.notes }}</dd>
                                    </template>
                                </dl>
                                <div
                                    v-if="!history"
                                    class="mt-4 flex flex-wrap gap-2"
                                >
                                    <Button
                                        variant="outline"
                                        @click="choose(ticket, 'reject')"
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
                                    class="mt-4"
                                >
                                    <Link
                                        :href="
                                            show(ticket.code_id, detailOptions)
                                        "
                                        @before="rememberPosition"
                                        >Code details <ChevronRight
                                    /></Link>
                                </Button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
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
                    if (!open && !form.processing) selected = null;
                }
            "
        >
            <DialogContent
                v-if="selected"
                :show-close-button="!form.processing"
                class="max-h-[88dvh] max-w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg"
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
                        >{{ selected.employee }} ({{ selected.employee_code }})
                        · {{ selected.workplace }}</DialogDescription
                    >
                </DialogHeader>
                <section
                    class="space-y-2 rounded-xl border bg-muted/40 p-4 text-sm"
                >
                    <h3 class="font-semibold">Reason</h3>
                    <p class="wrap-anywhere whitespace-pre-wrap">
                        {{ selected.reason }}
                    </p>
                    <p class="text-muted-foreground">
                        Filed {{ formatDateTime(selected.created_at) }}
                    </p>
                </section>
                <p class="text-sm">
                    {{
                        form.decision === 'approve'
                            ? 'The employee can use this code once within ' +
                              validHours +
                              ' hours.'
                            : 'The employee will see this decision and any note you include.'
                    }}
                </p>
                <form class="grid gap-4" @submit.prevent="submit">
                    <label class="grid gap-1.5 text-sm font-medium"
                        >Message visible to employee (optional)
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
                            :disabled="form.processing"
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
