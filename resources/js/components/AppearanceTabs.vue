<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        role="group"
        aria-label="Color theme"
        class="grid w-full max-w-sm grid-cols-3 gap-1 rounded-lg border bg-muted p-1"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            :class="[
                'dilg-tab-motion flex min-h-11 flex-col items-center justify-center rounded-md px-1 py-1.5 sm:flex-row sm:px-3.5',
                appearance === value
                    ? 'bg-card font-semibold text-primary shadow-xs'
                    : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
            ]"
        >
            <component :is="Icon" aria-hidden="true" class="size-4" />
            <span class="text-sm sm:ml-1.5">{{ label }}</span>
        </button>
    </div>
</template>
