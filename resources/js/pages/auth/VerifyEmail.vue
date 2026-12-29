<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Email verification',
        description: 'Open the link in your email to verify your account.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Email verification" />

    <div
        role="status"
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-emerald-800 dark:text-emerald-300"
    >
        A new verification link has been sent to your account email.
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" class="w-full">
            <Spinner v-if="processing" />
            Resend verification email
        </Button>

        <TextLink
            :href="logout()"
            as="button"
            class="mx-auto block min-h-11 text-sm"
        >
            Sign out
        </TextLink>
    </Form>
</template>
