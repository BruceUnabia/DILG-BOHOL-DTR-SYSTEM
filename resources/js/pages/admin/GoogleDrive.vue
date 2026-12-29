<script setup lang="ts">
import { Form, Head, Link, usePoll } from '@inertiajs/vue3';
import {
    CheckCircle2,
    CircleAlert,
    Clock3,
    CloudUpload,
    RefreshCw,
    RotateCcw,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/dtr';
import { index as attendance, show } from '@/routes/admin/attendance';
import {
    activate,
    connect,
    index,
    pause,
    test,
    transfer,
} from '@/routes/admin/google-drive';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Google Drive', href: index() }] },
});

const props = defineProps<{
    account: null | {
        account_email: string;
        enabled_at: string | null;
        paused_at: string | null;
        last_error: string | null;
    };
    ready: boolean;
    nextTransfer: string | null;
    configured: boolean;
    cleanup: boolean;
    stats: { failed: number; notTransferred: number; transferred: number };
    waitingCount: number;
    canTransfer: boolean;
    transferring: boolean;
    storageIssue: boolean;
    stalled: boolean;
    failures: { record: number; reason: string | null }[];
}>();

const cards = [
    {
        key: 'failed',
        title: 'Failed Transfer',
        icon: CircleAlert,
        color: 'text-red-700 dark:text-red-300',
    },
    {
        key: 'notTransferred',
        title: 'Not Transferred',
        icon: Clock3,
        color: 'text-amber-700 dark:text-amber-300',
    },
    {
        key: 'transferred',
        title: 'Transferred',
        icon: CheckCircle2,
        color: 'text-emerald-700 dark:text-emerald-300',
    },
] as const;
const byDate = ref(false);
const { start, stop } = usePoll(
    10000,
    {
        only: [
            'stats',
            'transferring',
            'canTransfer',
            'waitingCount',
            'stalled',
            'storageIssue',
            'failures',
            'account',
            'ready',
            'nextTransfer',
        ],
    },
    { autoStart: false },
);
watch(
    () => props.transferring,
    (active) => (active ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <main class="mx-auto w-full max-w-5xl space-y-5 p-4 text-sm md:p-6">
        <Head title="Google Drive" />
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Google Drive
                </h1>
                <p class="mt-1 text-muted-foreground">
                    Attendance photos for all employees across all workplaces
                </p>
            </div>
            <Button as-child variant="outline" class="min-h-11">
                <Link :href="index()" preserve-scroll
                    ><RefreshCw />Refresh</Link
                >
            </Button>
        </header>

        <section
            aria-label="Photo transfer status"
            aria-live="polite"
            class="grid gap-3 sm:grid-cols-3"
        >
            <div
                v-for="card in cards"
                :key="card.key"
                class="flex items-center justify-between gap-2 rounded-xl border bg-card p-4 sm:flex-col sm:items-start"
            >
                <h2 class="flex items-center gap-2 font-medium">
                    <component
                        :is="card.icon"
                        :class="card.color"
                        class="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    {{ card.title }}
                </h2>
                <p class="text-2xl font-semibold tabular-nums sm:text-3xl">
                    {{ stats[card.key].toLocaleString() }}
                </p>
            </div>
        </section>

        <div
            v-if="!configured || account?.last_error || stalled || storageIssue"
            role="alert"
            class="space-y-1 rounded-xl border border-amber-500/50 bg-amber-500/10 p-4 wrap-anywhere"
        >
            <p v-if="!configured">
                Ask IT to configure Google Drive before connecting.
            </p>
            <p v-if="account?.last_error">{{ account.last_error }}</p>
            <p v-if="stalled">
                Some photos have waited more than an hour. Ask IT to check the
                transfer queue.
            </p>
            <Link
                v-if="storageIssue"
                class="underline"
                :href="attendance({ query: { photo_status: 'issues' } })"
                >Check photos that could no longer be verified in storage</Link
            >
        </div>

        <div
            v-if="stats.failed"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">Failed transfers</h3>
                <Form
                    v-bind="transfer.form()"
                    v-slot="{ processing, errors }"
                    preserve-scroll
                >
                    <input type="hidden" name="trigger" value="retry" />
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="!ready || processing"
                    >
                        <RotateCcw />{{
                            processing
                                ? 'Queueing…'
                                : 'Retry ' +
                                  stats.failed.toLocaleString() +
                                  ' failed ' +
                                  (stats.failed === 1 ? 'photo' : 'photos')
                        }}
                    </Button>
                    <p
                        v-for="error in errors"
                        :key="error"
                        role="alert"
                        class="text-destructive"
                    >
                        {{ error }}
                    </p></Form
                >
            </div>
            <p
                v-for="failure in failures"
                :key="failure.record"
                class="wrap-anywhere"
            >
                <Link
                    class="mr-2 text-primary underline"
                    :href="show(failure.record)"
                    >Record #{{ failure.record }}</Link
                >
                {{ failure.reason ?? 'Transfer failed.' }}
            </p>
            <Link
                class="inline-block text-primary underline"
                :href="attendance({ query: { photo_status: 'failed' } })"
                >View all failed transfers</Link
            >
        </div>
        <section class="space-y-4 rounded-xl border bg-card p-5">
            <Form
                v-bind="transfer.form()"
                v-slot="{ errors, processing }"
                preserve-scroll
            >
                <input
                    type="hidden"
                    name="trigger"
                    :value="byDate ? 'filtered' : 'manual'"
                />
                <fieldset
                    :disabled="!ready || processing"
                    class="flex min-w-0 flex-wrap items-center justify-between gap-4"
                >
                    <div class="space-y-1">
                        <h2 class="text-base font-semibold">Transfer photos</h2>
                        <p class="text-muted-foreground" role="status">
                            <template v-if="!ready"
                                >Connect and test Google Drive to start
                                transferring photos.</template
                            >
                            <template v-else-if="transferring"
                                >Transfers are running. Photos stay under Not
                                Transferred until verified.</template
                            >
                            <template v-else-if="canTransfer"
                                >All workplaces are included. Choose dates to
                                limit the transfer.</template
                            >
                            <template v-else
                                >No photos are waiting to be
                                transferred.</template
                            >
                        </p>
                        <label
                            v-if="ready && canTransfer"
                            class="inline-flex min-h-11 cursor-pointer items-center gap-2"
                        >
                            <input
                                v-model="byDate"
                                type="checkbox"
                                class="size-4 accent-primary"
                            />
                            Choose dates
                        </label>
                        <div
                            v-if="byDate && canTransfer"
                            class="grid min-w-0 gap-3 sm:grid-cols-2"
                        >
                            <label class="min-w-0 space-y-1"
                                >From<Input type="date" name="date_from"
                            /></label>
                            <label class="min-w-0 space-y-1"
                                >Through<Input type="date" name="date_to"
                            /></label>
                        </div>
                        <p
                            v-for="error in errors"
                            :key="error"
                            role="alert"
                            class="text-destructive"
                        >
                            {{ error }}
                        </p>
                    </div>
                    <Button
                        type="submit"
                        class="min-h-11 w-full sm:w-auto"
                        :disabled="!ready || !canTransfer || processing"
                    >
                        <CloudUpload />{{
                            processing
                                ? 'Queueing…'
                                : byDate && canTransfer
                                  ? 'Transfer by date'
                                  : waitingCount
                                    ? 'Transfer ' +
                                      waitingCount.toLocaleString() +
                                      ' waiting ' +
                                      (waitingCount === 1 ? 'photo' : 'photos')
                                    : 'Transfer photos'
                        }}
                    </Button>
                </fieldset>
            </Form>
        </section>

        <details class="rounded-xl border bg-card px-5" :open="!ready">
            <summary class="cursor-pointer py-4 font-medium">
                Drive settings
                <span class="ml-2 text-xs font-normal text-muted-foreground">{{
                    nextTransfer
                        ? 'Next transfer · ' + formatDateTime(nextTransfer)
                        : ready
                          ? 'Connected · Weekly transfers off'
                          : account?.paused_at
                            ? 'Paused'
                            : account
                              ? 'Test required'
                              : 'Not connected'
                }}</span>
            </summary>
            <div class="space-y-4 border-t py-4">
                <p class="wrap-anywhere">
                    {{
                        account?.account_email ??
                        'Connect the department Google account.'
                    }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="configured"
                        as-child
                        :variant="account ? 'outline' : 'default'"
                        class="min-h-11"
                    >
                        <a :href="connect.url()">{{
                            account ? 'Reconnect' : 'Connect Google Drive'
                        }}</a>
                    </Button>
                    <Form
                        v-if="account && configured"
                        v-bind="test.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <Button
                            type="submit"
                            class="min-h-11"
                            :disabled="processing"
                            :variant="ready ? 'outline' : 'default'"
                        >
                            {{ processing ? 'Testing…' : 'Test connection' }}
                        </Button>
                    </Form>
                    <Form
                        v-if="ready"
                        v-bind="pause.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <Button
                            type="submit"
                            class="min-h-11"
                            variant="ghost"
                            :disabled="processing"
                            >Pause transfers</Button
                        >
                    </Form>
                </div>
                <div v-if="ready" class="space-y-2 border-t pt-4">
                    <h3 class="font-semibold">Weekly transfers</h3>
                    <p>Every Sunday at 1 AM, Manila time.</p>
                    <p class="text-muted-foreground">
                        {{
                            cleanup
                                ? 'With weekly transfers enabled, local copies are kept for at least seven days and removed only after Drive verification.'
                                : 'Local copies stay on the server.'
                        }}
                    </p>
                    <Form
                        v-if="!account?.enabled_at"
                        v-bind="activate.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <p
                            v-if="!stats.transferred"
                            class="text-muted-foreground"
                        >
                            Transfer a photo first to enable weekly transfers.
                        </p>
                        <Button
                            v-else
                            type="submit"
                            class="min-h-11"
                            variant="outline"
                            :disabled="processing"
                        >
                            {{
                                processing
                                    ? 'Verifying…'
                                    : 'Verify and enable weekly transfers'
                            }}
                        </Button>
                    </Form>
                </div>
            </div>
        </details>
    </main>
</template>
