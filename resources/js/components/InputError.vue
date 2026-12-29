<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <div v-show="message" role="alert" class="min-w-0">
        <p class="text-sm leading-5 font-medium wrap-anywhere text-destructive">
            {{ message }}
        </p>
    </div>
</template>
