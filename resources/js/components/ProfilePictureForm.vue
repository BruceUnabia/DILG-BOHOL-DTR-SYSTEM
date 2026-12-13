<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Upload } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/composables/useInitials';
import { destroy, store } from '@/routes/profile/picture';

const props = defineProps<{ name: string; picture?: string | null }>();
const form = useForm<{ picture: File | null }>({ picture: null });
const removal = useForm({});
const imageInput = ref<HTMLInputElement>();
const preview = ref<string>();
const dragging = ref(false);
const status = ref('');
const { getInitials } = useInitials();
const busy = computed(() => form.processing || removal.processing);

function clearSelection(): void {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }
    preview.value = undefined;
    form.reset('picture');
    if (imageInput.value) {
        imageInput.value.value = '';
    }
}

function select(file?: File): void {
    if (!file || busy.value) return;
    clearSelection();
    form.clearErrors();
    status.value = '';
    if (
        !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
        file.size > 2 * 1024 * 1024
    ) {
        form.setError(
            'picture',
            'Choose a JPG, PNG, or WebP image up to 2 MB.',
        );
        return;
    }
    form.picture = file;
    preview.value = URL.createObjectURL(file);
}

function save(): void {
    if (!form.picture || busy.value) return;
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            clearSelection();
            status.value = 'Profile picture saved.';
        },
    });
}

function remove(): void {
    removal.delete(destroy.url(), {
        preserveScroll: true,
        onSuccess: () => {
            clearSelection();
            form.clearErrors();
            status.value = 'Profile picture removed.';
        },
    });
}

onBeforeUnmount(() => {
    if (preview.value) URL.revokeObjectURL(preview.value);
});
</script>

<template>
    <section
        aria-labelledby="profile-picture-title"
        class="min-w-0 text-center"
    >
        <form class="flex flex-col items-center gap-3" @submit.prevent="save">
            <div
                class="flex w-full max-w-xs flex-col items-center gap-3 rounded-xl border border-transparent p-2"
                :class="dragging ? 'border-primary bg-primary/10' : ''"
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="
                    dragging = false;
                    select($event.dataTransfer?.files[0]);
                "
            >
                <Avatar
                    :key="preview || picture || 'initials'"
                    class="size-36 overflow-hidden rounded-full border-2 border-dashed bg-muted sm:size-40"
                >
                    <AvatarImage
                        v-if="preview || picture"
                        :src="preview || picture || ''"
                        :alt="preview ? 'Selected picture preview' : name"
                        class="object-cover"
                    />
                    <AvatarFallback
                        class="text-3xl font-semibold text-primary"
                        >{{ getInitials(name) }}</AvatarFallback
                    >
                </Avatar>
                <h3 id="profile-picture-title" class="text-sm font-medium">
                    Profile picture
                </h3>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="busy"
                    @click="imageInput?.click()"
                    ><Upload aria-hidden="true" /> Choose picture</Button
                >
                <input
                    ref="imageInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    hidden
                    @change="
                        select(($event.target as HTMLInputElement).files?.[0])
                    "
                />
                <p class="text-xs text-muted-foreground">
                    Drag an image here or browse. JPG, PNG or WebP, up to 2 MB
                    and 2,400 px per side.
                </p>
                <p v-if="form.picture" class="max-w-full text-sm break-all">
                    {{ form.picture.name }}
                </p>
            </div>
            <InputError :message="form.errors.picture" />
            <p
                v-if="status"
                role="status"
                class="text-sm text-muted-foreground"
            >
                {{ status }}
            </p>
            <div class="flex flex-wrap justify-center gap-2">
                <Button v-if="form.picture" type="submit" :disabled="busy"
                    >Save picture</Button
                >
                <Button
                    v-if="form.picture"
                    type="button"
                    variant="ghost"
                    :disabled="busy"
                    @click="clearSelection"
                    >Cancel</Button
                >
                <Button
                    v-else-if="picture"
                    type="button"
                    variant="outline"
                    :disabled="busy"
                    @click="remove"
                    >Remove picture</Button
                >
            </div>
        </form>
    </section>
</template>
