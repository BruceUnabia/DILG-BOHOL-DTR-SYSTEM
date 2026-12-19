<script setup lang="ts">
import { Form, Head, Link, usePoll } from '@inertiajs/vue3';
import { Cloud, HardDrive, RefreshCw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBytes, formatDateTime } from '@/lib/dtr';
import { index as attendance, show } from '@/routes/admin/attendance';
import {
    activate,
    connect,
    index,
    pause,
    test,
    transfer,
} from '@/routes/admin/google-drive';
import type { Paginated } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Google Drive', href: index() }] },
});

const props = defineProps<{
    account: null | {
        account_email: string;
        tested_at: string | null;
        enabled_at: string | null;
        paused_at: string | null;
        last_error: string | null;
        quota_used: number | null;
        quota_limit: number | null;
        quota_checked_at: string | null;
    };
    ready: boolean;
    nextTransfer: string | null;
    configured: boolean;
    cleanup: boolean;
    root: string;
    stats: {
        total: number;
        pending: number;
        queued: number;
        recovery: number;
        archived: number;
        failed: number;
        issues: number;
        local_bytes: number;
    };
    disk: { total: number; free: number };
    stalled: boolean;
    legacy: number;
    failures: { record: number; reason: string }[];
    history: Paginated<{
        id: number;
        trigger_type: string;
        started_at: string;
        finished_at: string | null;
        name: string | null;
        total: number | null;
        uploaded: number | null;
        failed: number | null;
        bytes: number | null;
    }>;
    employees: { id: number; employee_code: string; full_name: string }[];
    workplaces: { id: number; name: string }[];
}>();

const trigger = ref('filtered');
const { start, stop } = usePoll(
    10000,
    {
        only: [
            'history',
            'stats',
            'stalled',
            'failures',
            'account',
            'ready',
            'nextTransfer',
            'disk',
        ],
    },
    { autoStart: false },
);
watch(
    () => props.stats.queued,
    (count) => (count ? start() : stop()),
    { immediate: true },
);

const counts = computed(
    () =>
        [
            ['Pending', props.stats.pending, 'awaiting_upload'],
            ['In progress', props.stats.queued, 'uploading'],
            ['Local + Drive', props.stats.recovery, 'recovery'],
            ['Drive only', props.stats.archived, 'drive'],
            ['Failed', props.stats.failed, 'failed'],
        ] as const,
);
const volumes = computed(() =>
    [
        {
            title: 'Server disk',
            used: props.disk.total - props.disk.free,
            limit: props.disk.total,
            icon: HardDrive,
        },
        {
            title: 'Google account',
            used: props.account?.quota_used,
            limit: props.account?.quota_limit,
            icon: Cloud,
        },
    ].map((item) => ({
        ...item,
        percent:
            item.limit && item.used != null
                ? Math.floor((100 * item.used) / item.limit)
                : null,
    })),
);

function capacity(bytes: number): string {
    return bytes >= 2 ** 30
        ? (bytes / 2 ** 30).toFixed(1) + ' GB'
        : formatBytes(bytes);
}
const selectClass =
    'h-9 w-full rounded-md border border-input bg-background px-2 text-sm';
</script>

<template>
    <main class="mx-auto w-full max-w-6xl space-y-5 p-4 text-sm md:p-6">
        <Head title="Google Drive" />
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    Attendance photo archive
                </h1>
                <p class="mt-1 text-muted-foreground">
                    Review {{ stats.total }} watermarked photos across this
                    server and the department’s My Drive.
                </p>
            </div>
            <Button as-child variant="outline"
                ><Link :href="index()" preserve-scroll
                    ><RefreshCw /> Refresh</Link
                ></Button
            >
        </header>
        <div
            v-if="!configured || account?.last_error || stalled || stats.issues"
            role="alert"
            class="space-y-1 rounded-xl border border-amber-500/50 bg-amber-500/10 p-4"
        >
            <p v-if="!configured">
                Ask IT to configure the Google OAuth client and callback before
                connecting.
            </p>
            <p v-if="account?.last_error">{{ account.last_error }}</p>
            <p v-if="stalled">
                Some transfers have waited more than an hour. Ask IT to check
                the drive queue worker.
            </p>
            <Link
                v-if="stats.issues"
                class="underline"
                :href="attendance({ query: { photo_status: 'issues' } })"
                >Check storage for {{ stats.issues }} photos</Link
            >
        </div>
        <section
            class="grid grid-cols-2 gap-2 sm:grid-cols-5"
            aria-label="Photo counts"
        >
            <Link
                v-for="[label, count, filter] in counts"
                :key="filter"
                :href="attendance({ query: { photo_status: filter } })"
                class="rounded-xl border bg-card p-3 hover:border-primary sm:p-4"
            >
                <span class="text-muted-foreground">{{ label }}</span>
                <strong
                    class="mt-1 block text-2xl tabular-nums"
                    :class="{
                        'text-destructive': filter === 'failed' && count,
                    }"
                    >{{ count }}</strong
                >
            </Link>
        </section>
        <div class="grid items-start gap-5 lg:grid-cols-2">
            <section class="space-y-4 rounded-xl border bg-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">Department account</h2>
                    <span
                        class="rounded-full bg-muted px-3 py-1 text-xs font-medium"
                        >{{
                            !account
                                ? 'Disconnected'
                                : account.paused_at
                                  ? 'Paused'
                                  : ready
                                    ? 'Verified'
                                    : 'Test required'
                        }}</span
                    >
                </div>
                <div>
                    <p class="font-medium wrap-anywhere">
                        {{
                            account?.account_email ??
                            'Sign in with the designated department account.'
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Private folder in My Drive
                    </p>
                    <p class="mt-1 font-mono text-xs wrap-anywhere">
                        {{ root }}/2026/12-December/EMP-001/
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="configured"
                        as-child
                        :variant="account ? 'outline' : 'default'"
                        ><a :href="connect.url()">{{
                            account ? 'Reconnect' : 'Connect Google Drive'
                        }}</a></Button
                    >
                    <Form
                        v-if="account && configured"
                        v-bind="test.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <Button
                            type="submit"
                            :disabled="processing"
                            :variant="ready ? 'outline' : 'default'"
                            >{{
                                processing ? 'Testing…' : 'Test connection'
                            }}</Button
                        >
                    </Form>
                    <Form
                        v-if="ready"
                        v-bind="pause.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <Button
                            type="submit"
                            variant="ghost"
                            :disabled="processing"
                            >Pause transfers</Button
                        >
                    </Form>
                </div>
                <p v-if="!ready" class="text-xs text-muted-foreground">
                    The test creates the private folder if needed, then uploads,
                    retrieves and removes a temporary text file. A successful
                    test allows manual transfers.
                </p>
                <div
                    v-for="volume in volumes"
                    :key="volume.title"
                    class="space-y-2"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span class="flex items-center gap-2"
                            ><component :is="volume.icon" class="size-4" />{{
                                volume.title
                            }}</span
                        >
                        <span class="text-xs tabular-nums"
                            >{{
                                volume.used == null
                                    ? 'Usage unavailable'
                                    : capacity(volume.used)
                            }}
                            {{
                                volume.limit
                                    ? 'of ' + capacity(volume.limit)
                                    : ''
                            }}</span
                        >
                    </div>
                    <div
                        v-if="volume.percent !== null"
                        class="h-2 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            class="h-full rounded-full"
                            :class="
                                volume.percent >= 90
                                    ? 'bg-destructive'
                                    : volume.percent >= 80
                                      ? 'bg-amber-500'
                                      : 'bg-primary'
                            "
                            :style="{ width: volume.percent + '%' }"
                        />
                    </div>
                    <p
                        v-if="volume.percent !== null && volume.percent >= 80"
                        class="font-medium"
                        :class="{ 'text-destructive': volume.percent >= 90 }"
                    >
                        {{ volume.percent }}% used ·
                        {{
                            volume.percent >= 90
                                ? 'Free space urgently'
                                : 'Plan for additional storage'
                        }}
                    </p>
                </div>
                <p class="text-xs text-muted-foreground">
                    Local captures use {{ capacity(stats.local_bytes) }}.
                    <span v-if="account?.quota_checked_at"
                        >Google usage checked
                        {{ formatDateTime(account.quota_checked_at) }}.</span
                    >
                </p>
            </section>
            <section class="space-y-4 rounded-xl border bg-card p-5">
                <h2 class="text-base font-semibold">Transfer photos</h2>
                <Form
                    v-bind="transfer.form()"
                    v-slot="{ errors, processing }"
                    preserve-scroll
                >
                    <fieldset
                        :disabled="!ready || processing"
                        class="space-y-3 disabled:opacity-60"
                    >
                        <select
                            v-model="trigger"
                            name="trigger"
                            :class="selectClass"
                            aria-label="Transfer selection"
                        >
                            <option value="filtered">
                                Selected pending photos
                            </option>
                            <option value="manual">
                                All pending photos ({{ stats.pending }})
                            </option>
                            <option value="retry">
                                Retry failed transfers ({{ stats.failed }})
                            </option>
                        </select>
                        <div
                            v-if="trigger === 'filtered'"
                            class="grid min-w-0 gap-3 sm:grid-cols-2"
                        >
                            <label class="min-w-0 space-y-1"
                                >Employee<select
                                    name="employee_id"
                                    :class="selectClass"
                                >
                                    <option value="">All employees</option>
                                    <option
                                        v-for="person in employees"
                                        :key="person.id"
                                        :value="person.id"
                                    >
                                        {{ person.full_name }} ·
                                        {{ person.employee_code }}
                                    </option>
                                </select></label
                            >
                            <label class="min-w-0 space-y-1"
                                >Workplace<select
                                    name="workplace_id"
                                    :class="selectClass"
                                >
                                    <option value="">All workplaces</option>
                                    <option
                                        v-for="place in workplaces"
                                        :key="place.id"
                                        :value="place.id"
                                    >
                                        {{ place.name }}
                                    </option>
                                </select></label
                            >
                            <label class="min-w-0 space-y-1"
                                >Recorded from<Input
                                    type="date"
                                    name="date_from"
                            /></label>
                            <label class="min-w-0 space-y-1"
                                >Through<Input type="date" name="date_to"
                            /></label>
                        </div>
                        <p
                            v-for="error in errors"
                            :key="error"
                            class="text-destructive"
                            role="alert"
                        >
                            {{ error }}
                        </p>
                        <Button type="submit" :disabled="processing">{{
                            processing ? 'Queueing…' : 'Queue transfer'
                        }}</Button>
                    </fieldset>
                </Form>
                <div class="space-y-2 border-t pt-4">
                    <h3 class="font-semibold">
                        Weekly transfers ·
                        {{ ready && account?.enabled_at ? 'On' : 'Off' }}
                    </h3>
                    <p>
                        Every Sunday at 1 AM, Manila time.
                        <span v-if="nextTransfer"
                            >Next run on
                            {{ formatDateTime(nextTransfer) }}.</span
                        >
                    </p>
                    <p v-if="!cleanup" class="text-muted-foreground">
                        Local cleanup is off. Copies stay on the server until IT
                        enables cleanup.
                    </p>
                    <p v-else>
                        With weekly transfers on, the 2 AM cleanup verifies each
                        Drive copy again before removing its local copy. Photos
                        stay local for at least seven days after verification.
                    </p>
                    <Form
                        v-if="ready && !account?.enabled_at"
                        v-bind="activate.form()"
                        v-slot="{ processing }"
                        preserve-scroll
                    >
                        <p class="mb-2 text-muted-foreground">
                            Transfer a sample first. Activation downloads the
                            latest archived photo and verifies it against the
                            original.
                        </p>
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="
                                processing ||
                                !(stats.recovery || stats.archived)
                            "
                            >{{
                                processing
                                    ? 'Checking…'
                                    : 'Verify recovery and enable'
                            }}</Button
                        >
                    </Form>
                </div>
            </section>
        </div>
        <section
            v-if="failures.length"
            class="space-y-2 rounded-xl border bg-card p-5"
        >
            <h2 class="font-semibold">Recent failures</h2>
            <p v-for="failure in failures" :key="failure.record">
                <Link
                    class="mr-2 text-primary underline"
                    :href="show(failure.record)"
                    >Record #{{ failure.record }}</Link
                >{{ failure.reason }}
            </p>
        </section>
        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="text-base font-semibold">Transfer history</h2>
            <p v-if="!history.total" class="text-muted-foreground">
                No transfers yet. Queued transfers will appear here.
            </p>
            <div
                v-for="batch in history.data"
                :key="batch.id"
                class="grid gap-2 border-t pt-3 sm:grid-cols-3"
            >
                <div>
                    <strong class="capitalize"
                        >#{{ batch.id }} · {{ batch.trigger_type }}</strong
                    >
                    <p class="text-muted-foreground">
                        {{ batch.name ?? 'System' }} · {{ batch.started_at }}
                    </p>
                </div>
                <div>
                    {{ batch.uploaded ?? 0 }} of {{ batch.total ?? 0 }} verified
                    · {{ capacity(batch.bytes ?? 0) }}
                    <p v-if="batch.failed" class="text-destructive">
                        {{ batch.failed }} failed
                    </p>
                </div>
                <p>
                    {{
                        batch.finished_at
                            ? 'Finished ' + batch.finished_at
                            : 'In progress'
                    }}
                </p>
            </div>
            <PaginationLinks
                :links="history.links"
                :from="history.from"
                :to="history.to"
                :total="history.total"
            />
            <p v-if="legacy" class="text-xs text-muted-foreground">
                {{ legacy }} legacy photo records excluded from transfers and
                cleanup.
            </p>
        </section>
    </main>
</template>
