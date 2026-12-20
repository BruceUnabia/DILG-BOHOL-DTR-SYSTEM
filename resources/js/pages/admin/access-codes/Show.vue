<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import RequesterAvatar from '@/components/dtr/RequesterAvatar.vue';
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/dtr';
import { index, revoke } from '@/routes/admin/access-codes';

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
    uses?: {
        id: number;
        employee: string | null;
        result: string;
        ip_address: string | null;
        created_at: string;
    }[];
}>();

const resultTones: Record<string, BadgeTone> = {
    accepted: 'green',
    used: 'blue',
    invalid: 'red',
    expired: 'gray',
    revoked: 'red',
    workplace_inactive: 'yellow',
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
            :href="index({ query: { history: 1 } })"
            class="inline-flex w-fit items-center gap-2 text-sm font-medium text-primary hover:underline"
            ><ArrowLeft class="size-4" /> Request history</Link
        >
        <section class="grid gap-4 rounded-xl border bg-card p-5">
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
                class="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-sm wrap-anywhere"
            >
                <dt class="text-muted-foreground">Workplace</dt>
                <dd>{{ accessCode.workplace }}</dd>
                <dt class="text-muted-foreground">Reference</dt>
                <dd>{{ accessCode.label ?? '—' }}</dd>
                <dt class="text-muted-foreground">Issued by</dt>
                <dd>{{ accessCode.created_by ?? '—' }}</dd>
                <dt class="text-muted-foreground">Expires</dt>
                <dd>{{ formatDateTime(accessCode.expires_at) }}</dd>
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
        <section v-if="uses" class="overflow-hidden rounded-xl border bg-card">
            <h2 class="border-b px-4 py-2.5 text-sm font-semibold">
                Usage history (last 100 attempts)
            </h2>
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
                        <tr v-if="uses.length === 0">
                            <td
                                colspan="4"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                Not used yet.
                            </td>
                        </tr>
                        <tr v-for="use in uses" :key="use.id">
                            <td class="px-4 py-2 whitespace-nowrap">
                                {{ formatDateTime(use.created_at) }}
                            </td>
                            <td class="px-4 py-2">{{ use.employee ?? '—' }}</td>
                            <td class="px-4 py-2">
                                <StatusBadge
                                    :tone="resultTones[use.result] ?? 'gray'"
                                    :label="use.result.replace('_', ' ')"
                                />
                            </td>
                            <td class="px-4 py-2 font-mono text-xs">
                                {{ use.ip_address ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
