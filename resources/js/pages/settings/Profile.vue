<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import ProfilePictureForm from '@/components/ProfilePictureForm.vue';
import ProfileSectionHeading from '@/components/ProfileSectionHeading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{
    employment: {
        role: string;
        workplace: string | null;
        employeeCode: string | null;
        position: string | null;
        department: string | null;
    };
}>();

const employmentFields = computed(() => [
    ...(props.employment.employeeCode
        ? [
              { label: 'Employee code', value: props.employment.employeeCode },
              { label: 'Position', value: props.employment.position },
              { label: 'Department', value: props.employment.department },
          ]
        : []),
    { label: 'Role', value: props.employment.role },
    { label: 'Workplace', value: props.employment.workplace },
]);

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Profile settings" />

    <section class="space-y-6 rounded-xl border bg-card p-4 sm:p-7">
        <h1 class="text-center text-2xl font-semibold tracking-tight">
            Profile information
        </h1>

        <ProfileSectionHeading>Employment information</ProfileSectionHeading>
        <div
            class="grid min-w-0 gap-5 sm:grid-cols-[minmax(10rem,1fr)_minmax(0,2fr)] sm:items-start"
        >
            <ProfilePictureForm :name="user.name" :picture="user.avatar" />
            <dl class="grid min-w-0 gap-3">
                <div
                    v-for="field in employmentFields"
                    :key="field.label"
                    class="grid gap-1.5"
                >
                    <dt class="text-sm font-medium">{{ field.label }}</dt>
                    <dd
                        class="rounded-md border border-input bg-muted/30 px-3 py-2.5 text-sm wrap-anywhere"
                    >
                        {{ field.value || 'Not assigned' }}
                    </dd>
                </div>
            </dl>
        </div>

        <ProfileSectionHeading>Personal information</ProfileSectionHeading>
        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-1.5">
                    <Label for="name">Name</Label>
                    <Input
                        id="name"
                        aria-describedby="name-error"
                        :aria-invalid="!!errors.name"
                        class="h-10 w-full"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                        placeholder="Full name"
                    />
                    <InputError
                        class="mt-2"
                        id="name-error"
                        :message="errors.name"
                    />
                </div>

                <div class="grid content-start gap-1.5">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        aria-describedby="email-error"
                        :aria-invalid="!!errors.email"
                        type="email"
                        class="h-10 w-full"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                        placeholder="Email address"
                    />
                    <InputError
                        class="mt-2"
                        id="email-error"
                        :message="errors.email"
                    />
                </div>
            </div>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        class="min-h-11 text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Resend verification email
                    </Link>
                </p>

                <div
                    role="status"
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-emerald-800 dark:text-emerald-300"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex justify-end border-t pt-4">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                    >{{ processing ? 'Saving...' : 'Save changes' }}</Button
                >
            </div>
        </Form>
    </section>

    <DeleteUser />
</template>
