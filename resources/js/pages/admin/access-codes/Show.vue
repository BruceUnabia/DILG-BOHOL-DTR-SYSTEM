<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Copy } from '@lucide/vue';
import { ref } from 'vue';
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
        code: string;
        label: string | null;
        workplace: string;
        created_by: string | null;
        expires_at: string;
        revoked_at: string | null;
        status: 'active' | 'expired' | 'revoked';
        use_count?: number;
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
    invalid: 'red',
    expired: 'gray',
    revoked: 'red',
    workplace_inactive: 'yellow',
};

const copyMessage = ref('');

async function copyCode(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.accessCode.code);
        copyMessage.value = 'Code copied.';
    } catch {
        copyMessage.value = 'Select the code and copy it manually.';
    }
}

function revokeCode(): void {
    if (window.confirm(`Revoke access code ${props.accessCode.code}?`)) {
        router.post(
            revoke.url(props.accessCode.id),
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Head :title="`Access code ${accessCode.code}`" />
        <div class="grid gap-6 lg:grid-cols-[auto_1fr]">
            <section
                class="flex w-full flex-col items-start gap-3 rounded-xl border bg-card p-5 lg:max-w-sm"
            >
                <h2 class="font-semibold">Temporary access code</h2>
                <p class="text-sm text-muted-foreground">
                    {{ accessCode.workplace }}
                </p>
                <p
                    class="rounded-md border bg-muted px-3 py-2 font-mono text-2xl font-semibold tracking-widest"
                >
                    {{ accessCode.code }}
                </p>
                <p
                    v-if="accessCode.status === 'active'"
                    class="text-sm text-muted-foreground"
                >
                    Share this code with employees who cannot scan the workplace
                    QR. They can enter it on their attendance screen.
                </p>
                <Button
                    v-if="accessCode.status === 'active'"
                    variant="outline"
                    @click="copyCode"
                    ><Copy /> Copy code</Button
                >
                <p role="status" class="text-sm text-muted-foreground">
                    {{ copyMessage }}
                </p>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold tracking-tight">
                        Access code {{ accessCode.code }}
                    </h1>
                    <StatusBadge
                        :tone="
                            accessCode.status === 'active'
                                ? 'green'
                                : accessCode.status === 'revoked'
                                  ? 'red'
                                  : 'gray'
                        "
                        :label="accessCode.status"
                    />
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                    <dt class="text-muted-foreground">Label</dt>
                    <dd>{{ accessCode.label ?? '—' }}</dd>
                    <dt class="text-muted-foreground">Expires</dt>
                    <dd>{{ formatDateTime(accessCode.expires_at) }}</dd>
                    <template v-if="accessCode.revoked_at">
                        <dt class="text-muted-foreground">Revoked</dt>
                        <dd>{{ formatDateTime(accessCode.revoked_at) }}</dd>
                    </template>
                    <template v-if="uses">
                        <dt class="text-muted-foreground">Accepted entries</dt>
                        <dd>{{ accessCode.use_count }}</dd>
                    </template>
                    <dt class="text-muted-foreground">Created by</dt>
                    <dd>{{ accessCode.created_by ?? '—' }}</dd>
                </dl>
                <div class="flex gap-2">
                    <Button
                        v-if="accessCode.status === 'active'"
                        variant="destructive"
                        @click="revokeCode"
                        >Revoke</Button
                    >
                </div>
            </section>
        </div>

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
