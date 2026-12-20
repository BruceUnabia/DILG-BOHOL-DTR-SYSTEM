<script setup lang="ts">
import { ref, watch } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { getInitials } from '@/composables/useInitials';

const props = defineProps<{
    name: string;
    src: string | null;
    large?: boolean;
}>();
const missing = ref(false);
watch(
    () => props.src,
    () => {
        missing.value = false;
    },
);
</script>

<template>
    <div class="shrink-0">
        <Dialog v-if="src && !missing">
            <DialogTrigger as-child>
                <button
                    type="button"
                    class="block rounded-full ring-offset-2 hover:ring-2 hover:ring-primary focus-visible:ring-2"
                    :aria-label="'View profile picture of ' + name"
                >
                    <Avatar :class="large ? 'size-20' : 'size-12'">
                        <AvatarImage
                            :src="src"
                            :alt="name"
                            class="object-cover"
                            @loading-status-change="
                                missing = $event === 'error'
                            "
                        />
                        <AvatarFallback>{{ getInitials(name) }}</AvatarFallback>
                    </Avatar>
                </button>
            </DialogTrigger>
            <DialogContent class="max-w-sm">
                <DialogTitle class="pr-5 wrap-anywhere">{{ name }}</DialogTitle>
                <DialogDescription
                    >Requester’s profile picture</DialogDescription
                >
                <img
                    :src="src"
                    :alt="name"
                    class="max-h-[65svh] w-full rounded-lg object-contain"
                    @error="missing = true"
                />
            </DialogContent>
        </Dialog>
        <Avatar
            v-else
            :class="large ? 'size-20' : 'size-12'"
            :aria-label="'No profile picture for ' + name"
        >
            <AvatarFallback class="bg-primary/10 font-semibold text-primary">{{
                getInitials(name)
            }}</AvatarFallback>
        </Avatar>
    </div>
</template>
