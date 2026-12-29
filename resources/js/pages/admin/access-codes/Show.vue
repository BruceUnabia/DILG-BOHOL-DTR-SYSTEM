<script setup lang="ts">
import { useListContext } from '@/composables/useListContext';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import RequesterAvatar from '@/components/dtr/RequesterAvatar.vue';
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/dtr';
import { index, revoke } from '@/routes/admin/access-codes';
import { show as showAttendance } from '@/routes/admin/attendance';

const { returnQuery, restorePosition } = useListContext();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Access Codes', href: index() }] },
});

const props = defineProps<{
    accessCode: {
        id: number;
        employee: string | null;
        avatar: string | null;
        label: string | null;
        workplace: string;
        created_by: string | null;
        expires_at: string;
        revoked_at: string | null;
        status: 'approved' | 'used' | 'expired' | 'revoked' | 'retired';
    };
    attendance?: {
        id: number;
        transaction: string;
        type: string;
        recorded_at: string;
        voided: boolean;
    } | null;
    checks?: {
        id: number;
        employee: string | null;
        result: string;
        ip_address: string | null;
        created_at: string;
    }[];
}>();

const checkResults: Record<string, { label: string; tone: BadgeTone }> = {
    accepted: { label: 'Valid code', tone: 'blue' },
    used: { label: 'Already used', tone: 'red' },
    invalid: { label: 'Invalid code', tone: 'red' },
    expired: { label: 'Expired', tone: 'gray' },
    revoked: { label: 'Revoked', tone: 'red' },
    workplace_inactive: { label: 'Inactive workplace', tone: 'yellow' },
};

const form = useForm({ code: '' });

function revokeCode(): void {
    if (
        window.confirm(
            'Revoke this unused code? The employee will need a new request.',
        )
    ) {
        form.post(revoke.url(props.accessCode.id), { preserveScroll: true });
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-5 p-4 md:p-6">
        <Head title="Access code details" />
        <Link
            @success="restorePosition"
            :href="index({ query: { history: 1, ...returnQuery } })"
            class="inline-flex min-h-11 w-fit items-center gap-2 text-sm font-medium text-primary hover:underline"
            ><ArrowLeft class="size-4" /> Request history</Link
        >
        <section
            class="grid min-w-0 grid-cols-1 gap-4 rounded-xl border bg-card p-4 wrap-anywhere sm:p-5"
        >
            <div class="flex flex-wrap items-center gap-3">
                <RequesterAvatar
                    v-if="accessCode.employee"
                    :name="accessCode.employee"
                    :src="accessCode.avatar"
                    large
                />
                <h1 class="text-xl font-semibold tracking-tight">
                    {{ accessCode.employee ?? 'Legacy access code' }}
                </h1>
                <StatusBadge
                    class="capitalize"
                    :tone="
                        accessCode.status === 'approved'
                            ? 'green'
                            : accessCode.status === 'revoked'
                              ? 'red'
                              : 'gray'
                    "
                    :label="accessCode.status"
                />
            </div>
            <dl
                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm"
            >
                <dt class="text-muted-foreground">Workplace</dt>
                <dd>{{ accessCode.workplace }}</dd>
                <dt class="text-muted-foreground">Reference</dt>
                <dd>{{ accessCode.label ?? '—' }}</dd>
                <dt class="text-muted-foreground">Issued by</dt>
                <dd>{{ accessCode.created_by ?? '—' }}</dd>
                <dt class="text-muted-foreground">Expires</dt>
                <dd>{{ formatDateTime(accessCode.expires_at) }}</dd>
                <template v-if="checks && accessCode.status !== 'retired'">
                    <dt class="text-muted-foreground">Attendance</dt>
                    <dd v-if="attendance">
                        <Link
                            :href="showAttendance(attendance.id)"
                            class="font-medium text-primary underline underline-offset-4"
                            >{{ attendance.transaction }}</Link
                        >
                        &middot; {{ attendance.type }} &middot;
                        {{ formatDateTime(attendance.recorded_at) }}
                        <span
                            v-if="attendance.voided"
                            class="font-medium text-destructive"
                            >(Voided)</span
                        >
                    </dd>
                    <dd v-else-if="accessCode.status === 'used'">
                        Marked used without a linked attendance record.
                    </dd>
                    <dd v-else>No attendance recorded.</dd>
                </template>
                <template v-if="accessCode.revoked_at"
                    ><dt class="text-muted-foreground">Revoked</dt>
                    <dd>
                        {{ formatDateTime(accessCode.revoked_at) }}
                    </dd></template
                >
            </dl>
            <Button
                v-if="accessCode.status === 'approved'"
                variant="destructive"
                class="w-fit"
                :disabled="form.processing"
                @click="revokeCode"
                >Revoke code</Button
            >
            <InputError :message="form.errors.code" />
        </section>
        <details
            v-if="checks"
            class="overflow-hidden rounded-xl border bg-card"
        >
            <summary
                class="cursor-pointer px-4 py-3 text-sm font-semibold hover:bg-muted"
            >
                Code validation checks ({{
                    checks.length === 100 ? 'latest 100' : checks.length
                }})
            </summary>
            <p class="border-t px-4 py-3 text-sm text-muted-foreground">
                Each attempt checks whether the code is valid. A one-time code
                is used only when a time-in or time-out is saved.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Time</th>
                            <th class="px-4 py-2 font-medium">Employee</th>
                            <th class="px-4 py-2 font-medium">Result</th>
                            <th class="px-4 py-2 font-medium">IP address</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="checks.length === 0">
                            <td
                                colspan="4"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No validation attempts yet.
                            </td>
                        </tr>
                        <tr v-for="check in checks" :key="check.id">
                            <td class="px-4 py-2 whitespace-nowrap">
                                {{ formatDateTime(check.created_at) }}
                            </td>
                            <td class="px-4 py-2">
                                {{ check.employee ?? '—' }}
                            </td>
                            <td class="px-4 py-2">
                                <StatusBadge
                                    :tone="
                                        checkResults[check.result]?.tone ??
                                        'gray'
                                    "
                                    :label="
                                        checkResults[check.result]?.label ??
                                        check.result
                                    "
                                />
                            </td>
                            <td class="px-4 py-2 font-mono text-xs">
                                {{ check.ip_address ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</template>
