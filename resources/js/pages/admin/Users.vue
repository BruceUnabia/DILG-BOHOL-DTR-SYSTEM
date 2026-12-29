<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import { Eye, Search, Users } from '@lucide/vue';
import { ref } from 'vue';
import PaginationLinks from '@/components/dtr/PaginationLinks.vue';
import RequesterAvatar from '@/components/dtr/RequesterAvatar.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import FilterFeedback from '@/components/dtr/FilterFeedback.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTrigger,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useAutoFilters } from '@/composables/useAutoFilters';
import { index } from '@/routes/admin/users';
import type { Paginated } from '@/types/dtr';

defineOptions({ layout: { breadcrumbs: [{ title: 'Users', href: index() }] } });

const statuses = {
    pending: ['Pending', 'yellow'],
    approved: ['Code ready', 'green'],
    used: ['Used', 'blue'],
    expired: ['Expired', 'gray'],
    revoked: ['Revoked', 'red'],
    rejected: ['Rejected', 'red'],
    none: ['No code', 'gray'],
} as const;

type Officer = {
    id: number;
    name: string;
    employeeCode: string;
    position: string | null;
    avatar: string | null;
    active: boolean;
    timeIn: string | null;
    timeOut: string | null;
    status: keyof typeof statuses | null;
    email: string | null;
    department: string | null;
};

const props = defineProps<{
    users: Paginated<Officer>;
    search: string;
    workplace: string;
}>();
const query = ref(props.search);
const { busy, error, retry, retryable } = useAutoFilters(index.url(), () => ({
    search: query.value,
}));
usePoll(20000, { only: ['users'] });

function profileRows(officer: Officer): [string, string | null][] {
    return [
        ['Employee ID', officer.employeeCode],
        ['Position', officer.position],
        ['Department', officer.department],
        ['Workplace', props.workplace],
        ['Email', officer.email],
        ['Access code', statuses[officer.status ?? 'none'][0]],
    ];
}
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-5 p-4 md:p-6"
    >
        <Head title="Users" />
        <header
            class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
        >
            <div class="min-w-0">
                <h1 class="text-xl font-semibold tracking-tight">Users</h1>
                <p class="text-sm wrap-anywhere text-muted-foreground">
                    Field Officers · {{ workplace }}
                </p>
            </div>
            <label class="relative block w-full md:w-80 md:shrink-0">
                <span class="sr-only">Search by name or employee ID</span>
                <Search
                    class="absolute top-3.5 left-3 size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="query"
                    type="search"
                    placeholder="Search by name or employee ID"
                    class="h-11 pl-9"
                />
            </label>
        </header>
        <FilterFeedback
            :busy="busy"
            :error="error"
            :retryable="retryable"
            @retry="retry"
        />
        <template v-if="!busy && !error"
            ><section
                aria-label="Field Officers"
                :aria-busy="busy"
                class="rounded-xl border bg-card"
            >
                <div
                    class="flex items-center gap-2 border-b px-4 py-3 text-sm font-medium"
                >
                    <Users
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span aria-live="polite">{{
                        busy
                            ? 'Searching…'
                            : users.total +
                              (users.total === 1 ? ' officer' : ' officers')
                    }}</span>
                    <span class="ml-auto text-xs text-muted-foreground"
                        >Today’s attendance</span
                    >
                </div>
                <ul class="divide-y">
                    <li
                        v-for="officer in users.data"
                        :key="officer.id"
                        class="grid items-center gap-4 p-4 text-sm lg:grid-cols-[minmax(0,1fr)_11rem_7rem_6rem]"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <RequesterAvatar
                                :name="officer.name"
                                :src="officer.avatar"
                            />
                            <div class="min-w-0 wrap-anywhere">
                                <p class="font-semibold">{{ officer.name }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ officer.employeeCode
                                    }}<template v-if="officer.position">
                                        · {{ officer.position }}</template
                                    >
                                </p>
                            </div>
                        </div>
                        <dl class="grid grid-cols-2 gap-2 tabular-nums">
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Time in
                                </dt>
                                <dd class="font-medium">
                                    {{ officer.timeIn ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Time out
                                </dt>
                                <dd class="font-medium">
                                    {{ officer.timeOut ?? '—' }}
                                </dd>
                            </div>
                        </dl>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 lg:col-span-2"
                        >
                            <StatusBadge
                                :label="
                                    !officer.active
                                        ? 'Inactive'
                                        : officer.timeOut
                                          ? 'Day complete'
                                          : officer.timeIn
                                            ? 'Timed in'
                                            : 'No entries'
                                "
                                :tone="
                                    !officer.active
                                        ? 'gray'
                                        : officer.timeOut
                                          ? 'blue'
                                          : officer.timeIn
                                            ? 'green'
                                            : 'gray'
                                "
                            />
                            <Dialog>
                                <DialogTrigger as-child>
                                    <Button variant="outline" class="min-h-11">
                                        <Eye aria-hidden="true" /> View<span
                                            class="sr-only"
                                        >
                                            profile of {{ officer.name }}</span
                                        >
                                    </Button>
                                </DialogTrigger>
                                <DialogContent
                                    class="max-h-[90dvh] overflow-y-auto"
                                >
                                    <DialogHeader
                                        class="min-w-0 text-left wrap-anywhere"
                                    >
                                        <DialogTitle class="pr-8"
                                            >Employee information</DialogTitle
                                        >
                                        <DialogDescription
                                            >Field Officer ·
                                            {{ workplace }}</DialogDescription
                                        >
                                    </DialogHeader>
                                    <div
                                        class="flex min-w-0 items-center gap-3 max-sm:flex-col max-sm:text-center"
                                    >
                                        <RequesterAvatar
                                            :src="officer.avatar"
                                            :name="officer.name"
                                            large
                                        />
                                        <div class="min-w-0 space-y-1">
                                            <p
                                                class="text-lg font-semibold wrap-anywhere"
                                            >
                                                {{ officer.name }}
                                            </p>
                                            <StatusBadge
                                                :label="
                                                    officer.active
                                                        ? 'Active'
                                                        : 'Inactive'
                                                "
                                                :tone="
                                                    officer.active
                                                        ? 'green'
                                                        : 'gray'
                                                "
                                            />
                                        </div>
                                    </div>
                                    <dl class="min-w-0 divide-y text-sm">
                                        <div
                                            v-for="[
                                                label,
                                                value,
                                            ] in profileRows(officer)"
                                            :key="label"
                                            class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2.5"
                                        >
                                            <dt class="text-muted-foreground">
                                                {{ label }}
                                            </dt>
                                            <dd
                                                class="font-medium wrap-anywhere"
                                            >
                                                {{ value || 'Not provided' }}
                                            </dd>
                                        </div>
                                    </dl>
                                    <section
                                        class="rounded-lg bg-muted p-4 text-sm"
                                    >
                                        <h3 class="font-semibold">
                                            Today’s attendance
                                        </h3>
                                        <dl
                                            class="mt-3 grid grid-cols-2 gap-2 tabular-nums"
                                        >
                                            <div>
                                                <dt
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    Time in
                                                </dt>
                                                <dd>
                                                    {{ officer.timeIn ?? '—' }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    Time out
                                                </dt>
                                                <dd>
                                                    {{ officer.timeOut ?? '—' }}
                                                </dd>
                                            </div>
                                        </dl>
                                    </section>
                                </DialogContent>
                            </Dialog>
                        </div>
                    </li>
                </ul>
                <p
                    v-if="!users.data.length"
                    class="p-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        search
                            ? 'No matching officers. Try another name or employee ID.'
                            : 'No Field Officers are assigned to this workplace.'
                    }}
                </p>
            </section>
            <PaginationLinks
                v-if="users.last_page > 1"
                :links="users.links"
                :from="users.from"
                :to="users.to"
                :total="users.total"
            />
        </template>
    </div>
</template>
