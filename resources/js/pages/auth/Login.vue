<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ArrowRight, LockKeyhole, Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { redirect as googleLogin } from '@/routes/google';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Daily Time Record',
        description: 'Sign in with your employee account.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    demoLoginEnabled: boolean;
    googleEnabled: boolean;
}>();
</script>

<template>
    <div>
        <Head title="Sign in" />
        <p
            v-if="status"
            role="status"
            class="mb-4 text-center text-sm font-medium"
        >
            {{ status }}
        </p>
        <InputError
            v-if="$page.props.errors.google"
            class="mb-4"
            role="alert"
            :message="$page.props.errors.google"
        />
        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
        >
            <div class="mb-4 grid gap-2">
                <Label for="email" class="text-[15px] font-semibold">{{
                    demoLoginEnabled
                        ? 'Email or demo username'
                        : 'Email address'
                }}</Label>
                <div class="relative">
                    <Input
                        id="email"
                        aria-describedby="email-error"
                        name="email"
                        :type="demoLoginEnabled ? 'text' : 'email'"
                        required
                        autocomplete="username"
                        :placeholder="
                            demoLoginEnabled
                                ? 'Email or demo username'
                                : 'Enter your email address'
                        "
                        :aria-invalid="!!errors.email"
                        class="h-[49px] rounded-lg pl-11 shadow-none md:text-base"
                    />
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3.5 size-[19px] -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                </div>
                <InputError
                    id="email-error"
                    :message="errors.email"
                    role="alert"
                />
            </div>
            <div class="grid gap-2">
                <Label for="password" class="text-[15px] font-semibold"
                    >Password</Label
                >
                <div class="relative">
                    <PasswordInput
                        id="password"
                        aria-describedby="password-error"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        :aria-invalid="!!errors.password"
                        class="h-[49px] rounded-lg pl-11 shadow-none md:text-base"
                    />
                    <LockKeyhole
                        class="pointer-events-none absolute top-1/2 left-3.5 size-[19px] -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                </div>
                <InputError
                    id="password-error"
                    :message="errors.password"
                    role="alert"
                />
            </div>
            <div
                class="mt-2 mb-3 flex flex-wrap items-center justify-between gap-x-1"
            >
                <Label
                    for="remember"
                    class="min-h-11 cursor-pointer text-[13px] sm:text-sm"
                >
                    <Checkbox id="remember" name="remember" />Remember me
                </Label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="inline-flex min-h-11 items-center text-[13px] font-semibold underline sm:text-sm"
                    >Forgot password?</TextLink
                >
            </div>
            <Button
                type="submit"
                class="h-[49px] w-full cursor-pointer rounded-lg text-base font-bold"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" /><span role="status">{{
                    processing ? 'Signing in...' : 'Sign in'
                }}</span
                ><ArrowRight v-if="!processing" aria-hidden="true" />
            </Button>
        </Form>
        <template v-if="googleEnabled">
            <div
                class="my-4 flex items-center gap-3 text-sm text-muted-foreground before:h-px before:flex-1 before:bg-border after:h-px after:flex-1 after:bg-border"
            >
                or
            </div>
            <a
                :href="googleLogin.url()"
                class="flex h-[49px] w-full items-center justify-center gap-3 rounded-lg border border-input bg-card font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
            >
                <img src="/google-g.png" alt="" class="size-5" />Sign in with
                Google
            </a>
        </template>
    </div>
</template>
