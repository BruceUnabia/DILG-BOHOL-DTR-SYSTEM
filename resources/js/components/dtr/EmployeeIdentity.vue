<script setup lang="ts">
defineProps<{
    name: string;
    office?: string | null;
}>();
</script>

<template>
    <span class="block min-w-0 text-left leading-5 font-semibold wrap-anywhere">
        {{ name }}
        <span class="block text-xs leading-4 font-normal text-muted-foreground">
            <span class="sr-only">Assigned office </span
            >{{ office ?? 'Unassigned' }}
        </span>
    </span>
</template>
