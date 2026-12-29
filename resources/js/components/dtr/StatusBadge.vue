<script setup lang="ts">
import { computed } from 'vue';

export type BadgeTone = 'green' | 'red' | 'yellow' | 'gray' | 'blue' | 'violet';

const props = withDefaults(
    defineProps<{ tone?: BadgeTone; label: string; dot?: boolean }>(),
    { tone: 'gray', dot: true },
);

const toneClasses: Record<BadgeTone, string> = {
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/30',
    red: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-400 dark:ring-red-500/30',
    yellow: 'bg-amber-50 text-amber-800 ring-amber-600/25 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30',
    gray: 'bg-muted text-muted-foreground ring-border',
    blue: 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/30',
    violet: 'bg-violet-50 text-violet-700 ring-violet-600/20 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30',
};

const dotClasses: Record<BadgeTone, string> = {
    green: 'bg-emerald-500',
    red: 'bg-red-500',
    yellow: 'bg-amber-500',
    gray: 'bg-muted-foreground/60',
    blue: 'bg-sky-500',
    violet: 'bg-violet-500',
};

const classes = computed(() => toneClasses[props.tone]);
</script>

<template>
    <span
        class="inline-flex min-h-6 items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset"
        :class="classes"
    >
        <span
            v-if="dot"
            class="size-1.5 rounded-full"
            :class="dotClasses[tone]"
        />
        {{ label }}
    </span>
</template>
