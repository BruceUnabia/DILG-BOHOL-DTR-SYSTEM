<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import type { BadgeTone } from '@/components/dtr/StatusBadge.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/dtr';
import { index, revoke, show, store } from '@/routes/admin/access-codes';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Access Codes', href: index() }] },
});

type AccessCodeRow = {
    id: number;
    code: string;
    label: string | null;
    workplace: string;
    created_by: string | null;
    created_at: string | null;
    expires_at: string;
    revoked_at: string | null;
    status: 'active' | 'expired' | 'revoked';
    use_count?: number;
    last_used_at?: string | null;
};

defineProps<{
    accessCodes: AccessCodeRow[];
    workplaces: { id: number; name: string }[];
    defaultHours: number;
    selectedWorkplaceId: number | null;
}>();

const statusTones: Record<AccessCodeRow['status'], BadgeTone> = {
    active: 'green',
    expired: 'gray',
    revoked: 'red',
};

function revokeCode(code: AccessCodeRow): void {
    if (
        window.confirm(
            `Revoke access code ${code.code}? Employees will no longer be able to use it.`,
        )
    ) {
        router.post(revoke.url(code.id), {}, { preserveScroll: true });
    }
}
const showUsage = usePage().props.auth.isHumanResources;
</script>

<template>
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Head title="Temporary access codes" />
        <div>
            <h1 class="text-xl font-semibold tracking-tight">
                Temporary access codes
            </h1>
            <p class="text-sm text-muted-foreground">
                Give employees a code to enter when they cannot scan the
                permanent workplace QR.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            class="grid gap-3 rounded-xl border bg-card p-4 md:grid-cols-[1fr_1fr_140px_auto] md:items-end"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-1.5">
                <Label for="workplace_id">Workplace</Label>
                <select
                    id="workplace_id"
                    name="workplace_id"
                    :value="
                        workplaces.some(
                            (workplace) => workplace.id === selectedWorkplaceId,
                        )
                            ? selectedWorkplaceId
                            : workplaces[0]?.id
                    "
                    required
                    class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                >
                    <option
                        v-for="workplace in workplaces"
                        :key="workplace.id"
                        :value="workplace.id"
                    >
                        {{ workplace.name }}
                    </option>
                </select>
                <InputError :message="errors.workplace_id" />
            </div>
            <div class="grid gap-1.5">
                <Label for="label"
                    >Label
                    <span class="text-muted-foreground">(optional)</span></Label
                >
                <Input
                    id="label"
                    name="label"
                    placeholder="e.g. Front desk, morning shift"
                />
            </div>
            <div class="grid gap-1.5">
                <Label for="valid_for_hours">Valid for (hours)</Label>
                <Input
                    id="valid_for_hours"
                    name="valid_for_hours"
                    type="number"
                    min="1"
                    max="168"
                    :default-value="String(defaultHours)"
                    required
                />
                <InputError :message="errors.valid_for_hours" />
            </div>
            <Button
                type="submit"
                :disabled="processing || workplaces.length === 0"
                ><KeyRound /> Generate code</Button
            >
        </Form>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Code</th>
                        <th class="px-3 py-2 font-medium">Workplace</th>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="px-3 py-2 font-medium">Expires</th>
                        <th
                            v-if="showUsage"
                            class="px-3 py-2 text-right font-medium"
                        >
                            Uses
                        </th>
                        <th v-if="showUsage" class="px-3 py-2 font-medium">
                            Last used
                        </th>
                        <th class="px-3 py-2 font-medium">Created by</th>
                        <th class="px-3 py-2">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="accessCodes.length === 0">
                        <td
                            :colspan="showUsage ? 8 : 6"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No codes generated yet.
                        </td>
                    </tr>
                    <tr
                        v-for="code in accessCodes"
                        :key="code.id"
                        class="hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">
                            <Link
                                :href="show(code.id)"
                                class="font-mono font-semibold tracking-wider text-primary hover:underline"
                                >{{ code.code }}</Link
                            >
                            <div
                                v-if="code.label"
                                class="text-xs text-muted-foreground"
                            >
                                {{ code.label }}
                            </div>
                        </td>
                        <td class="px-3 py-2">{{ code.workplace }}</td>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :tone="statusTones[code.status]"
                                :label="code.status"
                            />
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ formatDateTime(code.expires_at) }}
                        </td>
                        <td
                            v-if="showUsage"
                            class="px-3 py-2 text-right tabular-nums"
                        >
                            {{ code.use_count }}
                        </td>
                        <td
                            v-if="showUsage"
                            class="px-3 py-2 whitespace-nowrap"
                        >
                            {{ formatDateTime(code.last_used_at) }}
                        </td>
                        <td class="px-3 py-2">{{ code.created_by ?? '—' }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <Button variant="ghost" size="sm" as-child
                                ><Link :href="show(code.id)">View</Link></Button
                            >
                            <Button
                                v-if="code.status === 'active'"
                                variant="ghost"
                                size="sm"
                                class="text-red-700 dark:text-red-300"
                                @click="revokeCode(code)"
                                >Revoke</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
