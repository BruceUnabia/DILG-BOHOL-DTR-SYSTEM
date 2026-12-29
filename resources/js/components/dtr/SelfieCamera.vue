<script setup lang="ts">
import { Camera, RotateCcw } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    cameraAvailabilityError,
    cameraErrorMessage,
    canvasToJpeg,
} from '@/lib/dtr';

const props = defineProps<{ locating: boolean; locationMissing: boolean }>();
const emit = defineEmits<{ captured: [file: File]; ready: [] }>();

const video = ref<HTMLVideoElement | null>(null);
const previewUrl = ref<string | null>(null);
const capturedFile = ref<File | null>(null);
const error = ref<string | null>(null);
const ready = ref(false);
let stream: MediaStream | null = null;
let closed = false;

async function startCamera(): Promise<void> {
    error.value = cameraAvailabilityError();
    if (error.value) return;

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
        if (ready.value) emit('ready');
    } catch (exception) {
        stopCamera();
        error.value = cameraErrorMessage(exception);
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
        stopCamera();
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
            v-show="!error"
            class="relative mx-auto aspect-[3/4] w-full max-w-xs overflow-hidden rounded-xl bg-neutral-900"
        >
            <video
                v-show="!previewUrl"
                ref="video"
                class="size-full object-cover"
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

        <div v-if="error" class="space-y-3">
            <p role="alert" class="text-sm">{{ error }}</p>
            <Button type="button" class="h-12 w-full" @click="startCamera"
                ><RotateCcw /> Retry camera</Button
            >
        </div>
        <div v-else class="flex gap-2">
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
                    :disabled="props.locating"
                    @click="retake"
                >
                    <RotateCcw /> Retake
                </Button>
                <Button
                    class="h-12 flex-1 text-base"
                    :disabled="props.locating || props.locationMissing"
                    @click="submit"
                >
                    {{ props.locating ? 'Locating…' : 'Use this photo' }}
                </Button>
            </template>
        </div>
    </div>
</template>
