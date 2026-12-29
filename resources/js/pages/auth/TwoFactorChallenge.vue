<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Recovery code',
            description: 'Enter one of your unused recovery codes.',
            buttonText: 'Use an authentication code',
        };
    }

    return {
        title: 'Authentication code',
        description: 'Enter the six-digit code from your authenticator app.',
        buttonText: 'Use a recovery code',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Two-factor authentication" />

    <div class="space-y-6">
        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            aria-label="Six-digit authentication code"
                            autocomplete="one-time-code"
                            inputmode="numeric"
                            :aria-invalid="!!errors?.code"
                            aria-describedby="otp-error"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            autofocus
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError id="otp-error" :message="errors?.code" />
                </div>
                <Button type="submit" class="w-full" :disabled="processing">{{
                    processing ? 'Verifying...' : 'Verify code'
                }}</Button>
                <div class="text-center text-sm text-muted-foreground">
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center font-medium text-foreground underline underline-offset-4"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="space-y-4"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <label class="block text-sm font-medium" for="recovery_code"
                    >Recovery code</label
                ><Input
                    id="recovery_code"
                    aria-describedby="recovery_code-error"
                    :aria-invalid="!!errors.recovery_code"
                    name="recovery_code"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    type="text"
                    placeholder="Enter recovery code"
                    v-focus
                    required
                />
                <InputError
                    id="recovery_code-error"
                    :message="errors.recovery_code"
                />
                <Button type="submit" class="w-full" :disabled="processing">{{
                    processing ? 'Verifying...' : 'Verify code'
                }}</Button>

                <div class="text-center text-sm text-muted-foreground">
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center font-medium text-foreground underline underline-offset-4"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
