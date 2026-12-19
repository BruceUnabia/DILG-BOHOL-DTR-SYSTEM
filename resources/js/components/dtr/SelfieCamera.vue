<script setup lang="ts">
import { Camera, RotateCcw } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { canvasToJpeg } from '@/lib/dtr';

const props = defineProps<{ busy?: boolean }>();
const emit = defineEmits<{ captured: [file: File] }>();

const video = ref<HTMLVideoElement | null>(null);
const previewUrl = ref<string | null>(null);
const capturedFile = ref<File | null>(null);
const error = ref<string | null>(null);
const ready = ref(false);
let stream: MediaStream | null = null;
let closed = false;

async function startCamera(): Promise<void> {
    error.value = null;

    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        error.value = 'The camera needs a secure (HTTPS) page.';

        return;
    }

    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: 'user',
                width: { ideal: 1280 },
                height: { ideal: 1280 },
            },
            audio: false,
        });

        if (closed || !video.value) {
            stopCamera();
            return;
        }

        video.value.srcObject = stream;
        await video.value.play();
        ready.value = !closed;
    } catch (exception) {
        stopCamera();
        error.value =
            exception instanceof Error && exception.name === 'NotAllowedError'
                ? 'Camera permission was denied. Allow camera access in your browser settings.'
                : 'Could not open the front camera.';
    }
}

function stopCamera(): void {
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    if (video.value) {
        video.value.srcObject = null;
    }
    ready.value = false;
}

async function capture(): Promise<void> {
    if (!video.value) {
        return;
    }

    error.value = null;
    try {
        const blob = await canvasToJpeg(video.value);
        if (closed) {
            return;
        }

        capturedFile.value = new File([blob], `selfie-${Date.now()}.jpg`, {
            type: 'image/jpeg',
        });
        previewUrl.value = URL.createObjectURL(blob);
        stopCamera();
    } catch {
        error.value = 'Could not take the photo. Try again.';
    }
}

async function retake(): Promise<void> {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }

    previewUrl.value = null;
    capturedFile.value = null;
    await startCamera();
}

function submit(): void {
    if (capturedFile.value) {
        emit('captured', capturedFile.value);
    }
}

onMounted(startCamera);
onBeforeUnmount(() => {
    closed = true;
    stopCamera();

    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

defineExpose({ retake });
</script>

<template>
    <div class="space-y-3">
        <div
            class="relative mx-auto aspect-[3/4] w-full max-w-xs overflow-hidden rounded-xl bg-neutral-900"
        >
            <video
                v-show="!previewUrl"
                ref="video"
                class="size-full -scale-x-100 object-cover"
                playsinline
                muted
            />
            <img
                v-if="previewUrl"
                :src="previewUrl"
                alt="Captured selfie"
                class="size-full object-cover"
            />
            <p
                v-if="!ready && !previewUrl && !error"
                class="absolute inset-0 grid place-items-center text-sm text-neutral-300"
            >
                Opening camera…
            </p>
        </div>

        <p
            v-if="error"
            class="text-center text-sm text-amber-700 dark:text-amber-400"
        >
            {{ error }}
        </p>

        <div class="flex gap-2">
            <Button
                v-if="!previewUrl"
                class="h-12 flex-1 text-base"
                :disabled="!ready"
                @click="capture"
            >
                <Camera class="size-5" /> Take photo
            </Button>
            <template v-else>
                <Button
                    variant="outline"
                    class="h-12 flex-1"
                    :disabled="props.busy"
                    @click="retake"
                >
                    <RotateCcw /> Retake
                </Button>
                <Button
                    class="h-12 flex-1 text-base"
                    :disabled="props.busy"
                    @click="submit"
                >
                    {{ props.busy ? 'Sending…' : 'Use this photo' }}
                </Button>
            </template>
        </div>
    </div>
</template>
