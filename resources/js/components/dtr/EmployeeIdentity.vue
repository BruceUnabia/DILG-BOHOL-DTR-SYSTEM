<script setup lang="ts">
import { getInitials } from '@/composables/useInitials';

defineProps<{
    showInitials?: boolean;
    name: string;
    code?: string;
    office?: string | null;
}>();
</script>

<template>
    <span :class="{ 'flex min-w-0 items-center gap-3': showInitials }">
        <span
            v-if="showInitials"
            aria-hidden="true"
            class="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-xs font-semibold lg:max-xl:hidden"
            >{{ getInitials(name) }}</span
        >
        <span
            class="block min-w-0 text-left leading-5 font-semibold wrap-anywhere"
        >
            {{ name }}
            <span
                class="block text-xs leading-4 font-normal text-muted-foreground"
            >
                <template v-if="code">{{ code }} / </template
                ><span class="sr-only">Assigned office </span
                >{{ office ?? 'Unassigned' }}
            </span>
        </span>
    </span>
</template>
