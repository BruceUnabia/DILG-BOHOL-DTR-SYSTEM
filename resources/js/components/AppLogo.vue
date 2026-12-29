<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { dilgThemeEnabled } from '@/lib/dilgTheme';

const name = usePage().props.name;
</script>

<template>
    <div class="flex min-w-0 items-center gap-2.5">
        <img
            v-if="dilgThemeEnabled"
            src="/dilg-seal.png"
            alt=""
            class="size-9 shrink-0"
        />
        <div
            v-else
            class="flex size-8 shrink-0 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
        >
            <AppLogoIcon
                class="size-5 fill-current text-white dark:text-black"
            />
        </div>
        <div
            v-if="dilgThemeEnabled"
            class="grid min-w-0 text-left group-data-[collapsible=icon]:sr-only"
        >
            <span class="truncate text-sm leading-tight font-semibold"
                >DILG Bohol</span
            >
            <span class="truncate text-xs leading-tight text-muted-foreground"
                >Daily Time Record</span
            >
        </div>
        <span v-else class="truncate text-sm leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
