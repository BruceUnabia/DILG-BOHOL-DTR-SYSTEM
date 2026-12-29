<script setup lang="ts">
import { Form, Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import ProfileSectionHeading from '@/components/ProfileSectionHeading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    edit,
    index,
    reactivate,
    store,
    update,
} from '@/routes/admin/employees';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Accounts', href: index() }] },
});

const props = defineProps<{
    employee: {
        id: number;
        employee_code: string;
        full_name: string;
        email: string | null;
        role: string;
        position: string | null;
        department: string | null;
        default_workplace_id: number | null;
        is_active: boolean;
    } | null;
    workplaces: { id: number; name: string }[];
    matchingAccount?: {
        id: number;
        name: string;
        email: string;
        role: string;
        employee_id: number | null;
        can_reactivate: boolean;
    } | null;
}>();

const form = useForm({
    role: props.employee?.role ?? 'pc',
    full_name: props.employee?.full_name ?? '',
    employee_code: props.employee?.employee_code ?? '',
    email: props.employee?.email ?? '',
    position: props.employee?.position ?? '',
    department: props.employee?.department ?? '',
    default_workplace_id: props.employee?.default_workplace_id ?? '',
    is_active: props.employee?.is_active ?? true,
    password: '',
});
const recordsAttendance = computed(() =>
    ['employee', 'field_officer', 'pc'].includes(form.role),
);
const workplaceRequired = computed(
    () =>
        ['admin', 'cluster_head', 'field_officer'].includes(form.role) ||
        (!props.employee && form.role === 'pc'),
);

function submit(): void {
    if (props.employee) {
        form.put(update.url(props.employee.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-4xl flex-col gap-5 p-4 md:p-6">
        <Head
            :title="employee ? `Edit ${employee.full_name}` : 'New account'"
        />
        <h1 class="text-xl font-semibold tracking-tight wrap-anywhere">
            {{ employee ? `Edit ${employee.full_name}` : 'New account' }}
        </h1>

        <div
            v-if="matchingAccount"
            class="space-y-2 rounded-lg border bg-card p-4"
        >
            <p class="font-medium">
                {{ matchingAccount.name }} · {{ matchingAccount.role }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ matchingAccount.email }} already exists. Verify that this is
                the same person before reusing the account.
            </p>
            <div class="flex gap-2">
                <Button
                    v-if="matchingAccount.employee_id"
                    variant="outline"
                    as-child
                >
                    <Link :href="edit(matchingAccount.employee_id)"
                        >Open employee account</Link
                    >
                </Button>
                <Form
                    v-if="matchingAccount.can_reactivate"
                    :action="reactivate(matchingAccount.id)"
                    #default="{ processing }"
                >
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                        >Confirm same person and reactivate</Button
                    >
                </Form>
            </div>
        </div>
        <form
            class="space-y-6 rounded-xl border bg-card p-4 sm:p-7"
            @submit.prevent="submit"
        >
            <ProfileSectionHeading
                >Employment information</ProfileSectionHeading
            >
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="grid gap-1.5 text-sm">
                    Role
                    <select
                        id="role"
                        aria-describedby="role-error"
                        :aria-invalid="!!form.errors.role"
                        v-model="form.role"
                        class="h-9 rounded-md border border-input bg-transparent px-2"
                    >
                        <option value="employee">Employee</option>
                        <option value="field_officer">Field Officer</option>
                        <option value="pc">PC (Program Coordinator)</option>
                        <option v-if="!employee" value="cluster_head">
                            Cluster Head
                        </option>
                        <option v-if="!employee" value="admin">
                            Office Admin
                        </option>
                        <option v-if="!employee" value="pd">
                            Provincial Director
                        </option>
                    </select>
                    <InputError id="role-error" :message="form.errors.role" />
                </label>

                <div v-if="recordsAttendance" class="grid gap-1.5">
                    <Label for="employee_code">Employee code</Label>
                    <Input
                        id="employee_code"
                        aria-describedby="employee_code-error"
                        :aria-invalid="!!form.errors.employee_code"
                        v-model="form.employee_code"
                        placeholder="EMP-004"
                        required
                    />
                    <InputError
                        id="employee_code-error"
                        :message="form.errors.employee_code"
                    />
                </div>

                <div v-if="recordsAttendance" class="contents">
                    <div class="grid gap-1.5">
                        <Label for="position">Position</Label>
                        <Input
                            id="position"
                            aria-describedby="position-error"
                            :aria-invalid="!!form.errors.position"
                            v-model="form.position"
                        />
                        <InputError
                            id="position-error"
                            :message="form.errors.position"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="department">Department</Label>
                        <Input
                            id="department"
                            aria-describedby="department-error"
                            :aria-invalid="!!form.errors.department"
                            v-model="form.department"
                        />
                        <InputError
                            id="department-error"
                            :message="form.errors.department"
                        />
                    </div>
                </div>

                <div v-if="form.role !== 'pd'" class="grid gap-1.5">
                    <Label for="default_workplace_id">
                        Default workplace{{
                            workplaceRequired ? ' (required)' : ''
                        }}
                    </Label>
                    <select
                        id="default_workplace_id"
                        aria-describedby="default_workplace_id-error"
                        :aria-invalid="!!form.errors.default_workplace_id"
                        v-model="form.default_workplace_id"
                        :required="workplaceRequired"
                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option value="" :disabled="workplaceRequired">
                            {{
                                workplaceRequired
                                    ? 'Select a workplace'
                                    : 'None'
                            }}
                        </option>
                        <option
                            v-for="workplace in workplaces"
                            :key="workplace.id"
                            :value="workplace.id"
                        >
                            {{ workplace.name }}
                        </option>
                    </select>
                    <InputError
                        id="default_workplace_id-error"
                        :message="form.errors.default_workplace_id"
                    />
                </div>

                <div class="flex items-end">
                    <label
                        class="flex min-h-11 w-fit cursor-pointer items-center gap-2 text-sm"
                    >
                        <Checkbox v-model="form.is_active" />
                        Active account
                    </label>
                </div>
            </div>
            <ProfileSectionHeading>Personal information</ProfileSectionHeading>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="full_name">Full name</Label>
                    <Input
                        id="full_name"
                        aria-describedby="full_name-error"
                        :aria-invalid="!!form.errors.full_name"
                        v-model="form.full_name"
                        required
                    />
                    <InputError
                        id="full_name-error"
                        :message="form.errors.full_name"
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="email">Login email</Label>
                    <Input
                        id="email"
                        aria-describedby="email-error"
                        :aria-invalid="!!form.errors.email"
                        v-model="form.email"
                        type="email"
                        :required="!!employee"
                    />
                    <p v-if="!employee" class="text-xs text-muted-foreground">
                        Leave blank to generate an internal sign-in address.
                        Internal addresses cannot receive email.
                    </p>
                    <InputError id="email-error" :message="form.errors.email" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="password">{{
                        employee
                            ? 'New password (leave blank to keep)'
                            : 'Password'
                    }}</Label>
                    <PasswordInput
                        id="password"
                        aria-describedby="password-error"
                        :aria-invalid="!!form.errors.password"
                        v-model="form.password"
                        autocomplete="new-password"
                        :required="!employee"
                    />
                    <InputError
                        id="password-error"
                        :message="form.errors.password"
                    />
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t pt-4">
                <Button variant="outline" as-child>
                    <Link
                        :href="
                            index({
                                query: {
                                    tab: employee ? 'employees' : 'staff',
                                },
                            })
                        "
                        >Cancel</Link
                    >
                </Button>
                <Button type="submit" :disabled="form.processing">{{
                    employee ? 'Save changes' : 'Create account'
                }}</Button>
            </div>
        </form>
    </div>
</template>
