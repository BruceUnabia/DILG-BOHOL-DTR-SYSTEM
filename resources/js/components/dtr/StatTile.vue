<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        label: string;
        value: number | string;
        tone?: 'default' | 'green' | 'red' | 'yellow';
        href?: NonNullable<InertiaLinkProps['href']>;
    }>(),
    { tone: 'default', href: undefined },
);

const valueClasses = {
    default: 'text-foreground',
    green: 'text-emerald-600 dark:text-emerald-400',
    red: 'text-red-600 dark:text-red-400',
    yellow: 'text-amber-600 dark:text-amber-400',
};
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="flex flex-col gap-1 p-4"
        :class="href ? 'transition-colors hover:bg-accent/50' : ''"
    >
        <span class="text-xs font-medium text-muted-foreground">{{
            label
        }}</span>
        <span
            class="text-2xl font-semibold tabular-nums"
            :class="Number(value) > 0 ? valueClasses[tone] : 'text-foreground'"
            >{{ value }}</span
        >
    </component>
</template>
