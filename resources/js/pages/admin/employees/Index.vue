<script setup lang="ts">
import { Head, Link, usePage, useRemember } from '@inertiajs/vue3';
import { Eye, Pencil, Search, ShieldCheck, UserPlus, Users } from '@lucide/vue';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, unref } from 'vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getInitials } from '@/composables/useInitials';
import { index as attendance } from '@/routes/admin/attendance';
import { create, edit, index, show, staff } from '@/routes/admin/employees';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Accounts', href: index() }] },
});

type Tab = 'staff' | 'employees';
type Sort = 'name' | 'name-desc' | 'detail' | 'workplace';
type Account = {
    id: number;
    name: string;
    email: string | null;
    avatar: string | null;
    role: string | null;
    detail: string | null;
    department: string | null;
    code: string | null;
    workplace: string | null;
    workplaceId: number | null;
    active: boolean;
    records: number | null;
    profileUrl: string;
    editUrl: string | null;
};

const props = defineProps<{
    canManageAccounts: boolean;
    canViewAttendance: boolean;
    officeAccounts: {
        id: number;
        name: string;
        email: string;
        role: string;
        workplace: string | null;
        workplace_id: number | null;
        is_active: boolean;
        avatar: string | null;
    }[];
    employees: {
        id: number;
        employee_code: string;
        full_name: string;
        email: string | null;
        position: string | null;
        role: string;
        department: string | null;
        workplace: string | null;
        workplace_id: number | null;
        is_active: boolean;
        avatar: string | null;
        attendance_records_count: number | null;
    }[];
}>();

const requestedTab = new URLSearchParams(usePage().url.split('?')[1]).get(
    'tab',
);
const state = unref(
    useRemember(
        {
            tab: (requestedTab === 'employees' ||
            (!requestedTab && !props.officeAccounts.length)
                ? 'employees'
                : 'staff') as Tab,
            search: '',
            role: '',
            workplace: '',
            status: '',
            sort: 'name' as Sort,
        },
        'Accounts/Directory',
    ),
);

const isStaff = computed(() => state.tab === 'staff');
const collator = new Intl.Collator('en-PH', {
    sensitivity: 'base',
    numeric: true,
});
const byName = (a: Account, b: Account) => collator.compare(a.name, b.name);
const staffRows = computed<Account[]>(() =>
    props.officeAccounts.map((account) => ({
        id: account.id,
        name: account.name,
        email: account.email,
        avatar: account.avatar,
        role: account.role,
        detail: account.role,
        department: null,
        code: null,
        workplace: account.workplace,
        workplaceId: account.workplace_id,
        active: account.is_active,
        records: null,
        profileUrl: staff.url(account.id),
        editUrl: null,
    })),
);
const employeeRows = computed<Account[]>(() =>
    props.employees.map((employee) => ({
        id: employee.id,
        name: employee.full_name,
        email: employee.email,
        avatar: employee.avatar,
        role: employee.role,
        detail: [employee.role, employee.position].filter(Boolean).join(' · '),
        department: employee.department,
        code: employee.employee_code,
        workplace: employee.workplace,
        workplaceId: employee.workplace_id,
        active: employee.is_active,
        records: props.canViewAttendance
            ? employee.attendance_records_count
            : null,
        profileUrl: show.url(employee.id),
        editUrl: props.canManageAccounts ? edit.url(employee.id) : null,
    })),
);
const rows = computed(() =>
    isStaff.value ? staffRows.value : employeeRows.value,
);
const roles = computed(() =>
    [...new Set(props.officeAccounts.map((account) => account.role))].sort(
        collator.compare,
    ),
);
const workplaces = computed(() => {
    const choices = new Map<number, string>();
    for (const account of [...staffRows.value, ...employeeRows.value]) {
        if (account.workplaceId !== null && account.workplace) {
            choices.set(account.workplaceId, account.workplace);
        }
    }
    return [...choices].sort((a, b) => collator.compare(a[1], b[1]));
});
const filtered = computed(() => {
    const search = state.search.trim().toLocaleLowerCase();
    return rows.value
        .filter((account) => {
            const searchFields = [
                account.name,
                account.email,
                account.role,
                account.detail,
                account.department,
                account.code,
                account.workplace,
            ];
            return (
                (!search ||
                    searchFields.some((value) =>
                        value?.toLocaleLowerCase().includes(search),
                    )) &&
                (!isStaff.value ||
                    !state.role ||
                    account.role === state.role) &&
                (!state.workplace ||
                    (state.workplace === 'unassigned'
                        ? account.workplaceId === null
                        : String(account.workplaceId) === state.workplace)) &&
                (!state.status ||
                    account.active === (state.status === 'active'))
            );
        })
        .sort((a, b) => {
            switch (state.sort) {
                case 'name-desc':
                    return byName(b, a);
                case 'detail':
                    return compareField(a.detail, b.detail) || byName(a, b);
                case 'workplace':
                    return (
                        compareField(a.workplace, b.workplace) || byName(a, b)
                    );
                default:
                    return byName(a, b);
            }
        });
});
const hasFilters = computed(() =>
    Boolean(
        state.search.trim() ||
        state.status ||
        state.workplace ||
        (isStaff.value && state.role),
    ),
);

function compareField(a: string | null, b: string | null): number {
    if (a === b) return 0;
    if (a === null) return 1;
    if (b === null) return -1;
    return collator.compare(a, b);
}

function clearFilters(): void {
    Object.assign(state, { search: '', role: '', workplace: '', status: '' });
}

const controlClass =
    'h-10 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring';
const rowClass =
    'grid gap-x-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,0.7fr)_minmax(0,1.5fr)] xl:items-center';
const tabClass =
    'dilg-tab-motion flex min-h-10 flex-1 items-center justify-center gap-2 rounded-md px-3 text-sm font-medium whitespace-nowrap text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:bg-background data-[state=active]:text-foreground data-[state=active]:shadow-sm sm:flex-none sm:px-4';
</script>

<template>
    <div class="mx-auto w-full max-w-screen-2xl space-y-5 p-4 md:p-7 xl:p-8">
        <Head title="Accounts" />
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-xl border border-primary/20 bg-primary/10 text-primary"
                >
                    <Users class="size-5" aria-hidden="true" />
                </span>
                <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">
                    Accounts
                </h1>
            </div>
            <Button v-if="canManageAccounts" as-child>
                <Link :href="create()"
                    ><UserPlus aria-hidden="true" /> New account</Link
                >
            </Button>
        </header>

        <TabsRoot
            :model-value="state.tab"
            @update:model-value="
                state.tab = $event === 'employees' ? 'employees' : 'staff'
            "
            class="space-y-4"
        >
            <TabsList
                aria-label="Account types"
                class="flex w-full gap-1 rounded-lg border bg-muted/65 p-1 sm:w-fit"
            >
                <TabsTrigger value="staff" :class="tabClass">
                    <ShieldCheck
                        class="hidden size-4 min-[380px]:block"
                        aria-hidden="true"
                    />
                    Staff accounts
                    <span
                        class="rounded-md bg-muted px-1.5 text-xs tabular-nums"
                        >{{ officeAccounts.length }}</span
                    >
                </TabsTrigger>
                <TabsTrigger value="employees" :class="tabClass">
                    <Users
                        class="hidden size-4 min-[380px]:block"
                        aria-hidden="true"
                    />
                    Employees
                    <span
                        class="rounded-md bg-muted px-1.5 text-xs tabular-nums"
                        >{{ employees.length }}</span
                    >
                </TabsTrigger>
            </TabsList>

            <TabsContent
                :key="state.tab"
                :value="state.tab"
                class="dilg-tab-panel-enter rounded-xl border bg-card outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <div class="space-y-4 p-4 sm:p-5">
                    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:flex">
                        <label
                            class="col-span-2 grid min-w-0 flex-[1.6] gap-1.5 text-sm font-medium"
                        >
                            Search
                            <span class="relative">
                                <Search
                                    class="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    v-model="state.search"
                                    type="search"
                                    :placeholder="
                                        isStaff
                                            ? 'Name or email'
                                            : 'Name, email, or employee ID'
                                    "
                                    :class="[controlClass, 'pl-9']"
                                />
                            </span>
                        </label>
                        <label
                            v-if="isStaff"
                            class="grid min-w-0 flex-1 gap-1.5 text-sm font-medium"
                        >
                            Role
                            <select v-model="state.role" :class="controlClass">
                                <option value="">All roles</option>
                                <option v-for="role in roles" :key="role">
                                    {{ role }}
                                </option>
                            </select>
                        </label>
                        <label
                            class="grid min-w-0 flex-1 gap-1.5 text-sm font-medium"
                        >
                            Workplace
                            <select
                                v-model="state.workplace"
                                :class="controlClass"
                            >
                                <option value="">All workplaces</option>
                                <option
                                    v-for="[id, name] in workplaces"
                                    :key="id"
                                    :value="String(id)"
                                >
                                    {{ name }}
                                </option>
                                <option value="unassigned">Unassigned</option>
                            </select>
                        </label>
                        <label
                            class="grid min-w-0 flex-[0.8] gap-1.5 text-sm font-medium"
                        >
                            Status
                            <select
                                v-model="state.status"
                                :class="controlClass"
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </label>
                        <label
                            class="grid min-w-0 flex-1 gap-1.5 text-sm font-medium"
                        >
                            Sort by
                            <select v-model="state.sort" :class="controlClass">
                                <option value="name">Name (A?Z)</option>
                                <option value="name-desc">Name (Z?A)</option>
                                <option value="detail">
                                    {{ isStaff ? 'Role' : 'Position' }}
                                </option>
                                <option value="workplace">Workplace</option>
                            </select>
                        </label>
                    </div>
                    <div
                        class="flex min-h-8 flex-wrap items-center justify-between gap-2"
                    >
                        <p
                            role="status"
                            class="text-sm text-muted-foreground tabular-nums"
                        >
                            {{
                                hasFilters
                                    ? `${filtered.length} of ${rows.length}`
                                    : rows.length
                            }}
                            {{
                                isStaff
                                    ? rows.length === 1
                                        ? 'staff account'
                                        : 'staff accounts'
                                    : rows.length === 1
                                      ? 'employee'
                                      : 'employees'
                            }}
                        </p>
                        <Button
                            v-if="hasFilters"
                            size="sm"
                            variant="ghost"
                            type="button"
                            @click="clearFilters"
                            >Clear filters</Button
                        >
                    </div>
                </div>

                <div
                    v-if="filtered.length"
                    :class="rowClass"
                    aria-hidden="true"
                    class="hidden border-y bg-muted/50 px-5 py-3 text-xs font-semibold text-muted-foreground xl:grid"
                >
                    <span>Account</span>
                    <span>{{ isStaff ? 'Role' : 'Position' }}</span>
                    <span>{{ isStaff ? 'Workplace' : 'Employee code' }}</span>
                    <span>Status</span>
                    <span class="text-right">Actions</span>
                </div>

                <ul
                    v-if="filtered.length"
                    class="divide-y border-t xl:border-t-0"
                >
                    <li
                        v-for="account in filtered"
                        :key="account.id"
                        :class="rowClass"
                        class="grid-cols-2 gap-y-4 px-4 py-4 text-sm transition-colors hover:bg-muted/25 sm:px-5 xl:gap-y-0"
                    >
                        <div
                            class="col-span-2 flex min-w-0 items-center gap-3 xl:col-span-1"
                        >
                            <Avatar
                                class="size-10 shrink-0 rounded-lg border bg-primary/10"
                            >
                                <AvatarImage
                                    v-if="account.avatar"
                                    :src="account.avatar"
                                    alt=""
                                    class="object-cover"
                                />
                                <AvatarFallback
                                    class="rounded-lg bg-primary/10 text-sm font-semibold text-primary"
                                    aria-hidden="true"
                                    >{{
                                        getInitials(account.name)
                                    }}</AvatarFallback
                                >
                            </Avatar>
                            <div class="min-w-0">
                                <Link
                                    :href="account.profileUrl"
                                    class="font-semibold break-words underline-offset-4 hover:underline"
                                    >{{ account.name }}</Link
                                >
                                <p
                                    v-if="!isStaff"
                                    class="mt-0.5 text-xs wrap-anywhere text-muted-foreground"
                                >
                                    {{ account.workplace ?? 'Unassigned' }}
                                </p>
                                <p
                                    v-if="account.email"
                                    class="mt-0.5 text-xs break-words text-muted-foreground"
                                >
                                    {{ account.email }}
                                </p>
                            </div>
                        </div>
                        <div class="min-w-0">
                            <span
                                class="mb-1 block text-xs text-muted-foreground xl:sr-only"
                                >{{ isStaff ? 'Role' : 'Position' }}</span
                            >
                            <p class="font-medium break-words">
                                {{ account.detail ?? '?' }}
                            </p>
                            <p
                                v-if="account.department"
                                class="mt-0.5 text-xs break-words text-muted-foreground"
                            >
                                {{ account.department }}
                            </p>
                        </div>
                        <div class="min-w-0">
                            <span
                                class="mb-1 block text-xs text-muted-foreground xl:sr-only"
                                >{{
                                    isStaff ? 'Workplace' : 'Employee code'
                                }}</span
                            >
                            <p
                                :class="{
                                    'text-muted-foreground':
                                        isStaff && !account.workplace,
                                }"
                                class="break-words"
                            >
                                {{
                                    isStaff
                                        ? (account.workplace ?? 'Unassigned')
                                        : account.code
                                }}
                            </p>
                        </div>
                        <div class="self-center">
                            <span class="sr-only">Status</span>
                            <StatusBadge
                                :tone="account.active ? 'green' : 'gray'"
                                :label="account.active ? 'Active' : 'Inactive'"
                            />
                        </div>
                        <div
                            class="flex flex-wrap items-center justify-end gap-1.5"
                        >
                            <Link
                                v-if="account.code && account.records !== null"
                                :href="
                                    attendance({
                                        query: { search: account.code },
                                    })
                                "
                                class="rounded-md px-2 py-2 text-xs whitespace-nowrap text-muted-foreground underline-offset-4 hover:text-primary hover:underline"
                            >
                                {{ account.records }}
                                {{
                                    account.records === 1 ? 'record' : 'records'
                                }}
                            </Link>
                            <Button
                                v-if="account.editUrl"
                                as-child
                                variant="ghost"
                                size="sm"
                            >
                                <Link
                                    :href="account.editUrl"
                                    :aria-label="'Edit ' + account.name"
                                    ><Pencil aria-hidden="true" /> Edit</Link
                                >
                            </Button>
                            <Button as-child variant="outline" size="sm">
                                <Link
                                    :href="account.profileUrl"
                                    :aria-label="'View ' + account.name"
                                    ><Eye aria-hidden="true" /> View</Link
                                >
                            </Button>
                        </div>
                    </li>
                </ul>

                <div
                    v-else
                    class="flex flex-col items-center gap-2 border-t px-5 py-12 text-center"
                >
                    <Search
                        class="size-6 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <h2 class="font-semibold">
                        {{
                            hasFilters
                                ? 'No accounts match your filters'
                                : isStaff
                                  ? 'No staff accounts'
                                  : 'No employees'
                        }}
                    </h2>
                    <Button
                        v-if="hasFilters"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-2"
                        @click="clearFilters"
                        >Clear filters</Button
                    >
                </div>
            </TabsContent>
        </TabsRoot>
    </div>
</template>
