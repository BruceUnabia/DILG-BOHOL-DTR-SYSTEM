<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dilgThemeEnabled } from '@/lib/dilgTheme';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-4 md:p-10"
        :class="{ 'dilg-auth': dilgThemeEnabled }"
    >
        <section
            v-if="dilgThemeEnabled"
            class="dilg-brand-panel relative isolate hidden flex-col justify-between self-stretch overflow-hidden rounded-xl px-10 py-9 lg:flex xl:px-14 xl:py-12"
        >
            <Link
                :href="home()"
                class="relative w-fit text-sm font-semibold text-white hover:underline"
            >
                DILG Bohol Provincial Office
            </Link>
            <div class="relative py-8">
                <p
                    class="mb-4 text-xs font-semibold tracking-widest text-[var(--dilg-gold)] uppercase"
                >
                    Employee attendance
                </p>
                <p
                    class="max-w-sm text-3xl leading-tight font-semibold tracking-tight xl:text-4xl"
                >
                    Daily Time<br />Record
                </p>
            </div>
            <p class="relative max-w-xs text-sm text-blue-100">
                Department of the Interior and Local Government
            </p>
        </section>

        <div
            class="w-full max-w-sm"
            :class="{ 'dilg-auth-form': dilgThemeEnabled }"
        >
            <div class="flex flex-col gap-5">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 font-medium"
                        :class="{ 'lg:hidden': dilgThemeEnabled }"
                    >
                        <AppLogo v-if="dilgThemeEnabled" />
                        <div
                            v-else
                            class="mb-1 flex h-9 w-9 items-center justify-center rounded-md"
                        >
                            <AppLogoIcon
                                class="size-9 fill-current text-[var(--foreground)] dark:text-white"
                            />
                        </div>
                        <span v-if="!dilgThemeEnabled" class="sr-only">{{
                            title
                        }}</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-2xl font-semibold">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
