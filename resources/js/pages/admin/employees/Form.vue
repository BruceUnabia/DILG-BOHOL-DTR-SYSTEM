<script setup lang="ts">
import { Form, Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store, update } from '@/routes/admin/employees';
import {
    destroy as removeFace,
    store as enrollFace,
} from '@/routes/admin/employees/face-enrollment';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Employees', href: index() }] },
});

const props = defineProps<{
    employee: {
        id: number;
        employee_code: string;
        full_name: string;
        email: string | null;
        face_enrolled: boolean;
        position: string | null;
        department: string | null;
        default_workplace_id: number | null;
        is_active: boolean;
    } | null;
    workplaces: { id: number; name: string }[];
}>();

const form = useForm({
    role: props.employee ? undefined : 'employee',
    full_name: props.employee?.full_name ?? '',
    employee_code: props.employee?.employee_code ?? '',
    email: props.employee?.email ?? '',
    position: props.employee?.position ?? '',
    department: props.employee?.department ?? '',
    default_workplace_id:
        props.employee?.default_workplace_id ?? props.workplaces[0]?.id ?? null,
    is_active: props.employee?.is_active ?? true,
    password: '',
});

function submit(): void {
    if (props.employee) {
        form.put(update.url(props.employee.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <Head :title="employee ? `Edit ${employee.full_name}` : 'New employee'" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <h1 class="text-xl font-semibold tracking-tight">
            {{ employee ? `Edit ${employee.full_name}` : 'New account' }}
        </h1>

        <form
            class="max-w-xl space-y-4 rounded-xl border bg-card p-4"
            @submit.prevent="submit"
        >
            <label v-if="!employee" class="grid gap-1.5 text-sm">
                Role
                <select
                    v-model="form.role"
                    class="h-9 rounded-md border border-input bg-transparent px-2"
                >
                    <option value="employee">Employee</option>
                    <option value="admin">Office Admin</option>
                    <option value="pd">Provincial Director</option>
                </select>
                <InputError :message="form.errors.role" />
            </label>
            <div class="grid gap-4 sm:grid-cols-[160px_1fr]">
                <div
                    v-if="employee || form.role === 'employee'"
                    class="grid gap-1.5"
                >
                    <Label for="employee_code">Employee ID</Label>
                    <Input
                        id="employee_code"
                        v-model="form.employee_code"
                        placeholder="EMP-004"
                        required
                    />
                    <InputError :message="form.errors.employee_code" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="full_name">Full name</Label>
                    <Input id="full_name" v-model="form.full_name" required />
                    <InputError :message="form.errors.full_name" />
                </div>
            </div>
            <div class="grid gap-1.5">
                <Label for="email">Login email</Label>
                <Input id="email" v-model="form.email" type="email" required />
                <InputError :message="form.errors.email" />
            </div>
            <div
                v-if="employee || form.role === 'employee'"
                class="grid gap-4 sm:grid-cols-2"
            >
                <div class="grid gap-1.5">
                    <Label for="position">Position</Label>
                    <Input id="position" v-model="form.position" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="department">Department</Label>
                    <Input id="department" v-model="form.department" />
                </div>
            </div>
            <div v-if="form.role !== 'pd'" class="grid gap-1.5">
                <Label for="default_workplace_id">Default workplace</Label>
                <select
                    id="default_workplace_id"
                    v-model="form.default_workplace_id"
                    :required="form.role === 'admin'"
                    class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                >
                    <option :value="null">None</option>
                    <option
                        v-for="workplace in workplaces"
                        :key="workplace.id"
                        :value="workplace.id"
                    >
                        {{ workplace.name }}
                    </option>
                </select>
                <InputError :message="form.errors.default_workplace_id" />
            </div>
            <div class="grid gap-1.5">
                <Label for="password">{{
                    employee ? 'New password (leave blank to keep)' : 'Password'
                }}</Label>
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    autocomplete="new-password"
                    :required="!employee"
                />
                <InputError :message="form.errors.password" />
            </div>
            <label class="flex items-center gap-2 text-sm">
                <Checkbox v-model="form.is_active" />
                Active (can log in and record attendance)
            </label>
            <Button type="submit" :disabled="form.processing">{{
                employee ? 'Save changes' : 'Create account'
            }}</Button>
        </form>
        <section
            v-if="employee"
            class="max-w-xl space-y-4 rounded-xl border bg-card p-4"
        >
            <h2 class="font-semibold">Face enrollment</h2>
            <p class="text-sm text-muted-foreground">
                {{
                    employee.face_enrolled
                        ? 'Enrolled'
                        : 'Enrollment required for face verification'
                }}
            </p>
            <Form
                :action="enrollFace(employee.id)"
                reset-on-success
                #default="{ errors, processing }"
                class="space-y-2"
            >
                <label class="grid gap-1 text-sm">
                    Reference photo
                    <Input
                        name="face_capture"
                        type="file"
                        accept="image/jpeg,image/png"
                        required
                    />
                </label>
                <InputError :message="errors.face_capture" />
                <Button type="submit" :disabled="processing">{{
                    employee.face_enrolled ? 'Replace reference' : 'Enroll face'
                }}</Button>
            </Form>
            <Form
                v-if="employee.face_enrolled"
                :action="removeFace(employee.id)"
                #default="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing"
                    >Remove enrollment</Button
                >
            </Form>
        </section>
    </div>
</template>
