<script setup lang="ts">
import { Html5Qrcode } from 'html5-qrcode';
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';

import { Button } from '@/components/ui/button';
import { cameraAvailabilityError, cameraErrorMessage } from '@/lib/dtr';

const emit = defineEmits<{ decoded: [value: string]; retry: [] }>();

const elementId = `qr-reader-${useId()}`.replace(/[^a-zA-Z0-9-]/g, '');
const error = ref<string | null>(null);
const starting = ref(true);
let scanner: Html5Qrcode | null = null;
let scannerStart: Promise<void> | null = null;
let scannerStop: Promise<void> | null = null;
let closed = false;
let handled = false;

function stopScanner(): Promise<void> {
    scannerStop ??= (async () => {
        try {
            await scannerStart;
            await scanner?.stop();
        } catch {
            // Starting failed or the scanner already stopped.
        }
    })();

    return scannerStop;
}

onMounted(async () => {
    error.value = cameraAvailabilityError();
    if (error.value) {
        starting.value = false;

        return;
    }

    scanner = new Html5Qrcode(elementId, false);

    const reader = document.getElementById(elementId);
    try {
        scannerStart = scanner
            .start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: (width, height) => {
                        const size = Math.min(
                            240,
                            Math.floor(Math.min(width, height) * 0.8),
                        );
                        return { width: size, height: size };
                    },
                },
                async (decodedText) => {
                    if (handled || closed) {
                        return;
                    }

                    handled = true;
                    await stopScanner();
                    if (!closed) {
                        emit('decoded', decodedText);
                    }
                },
                undefined,
            )
            .then(async () => {
                // The library resolves start() before the browser finishes video.play().
                const video = reader?.querySelector('video');
                if (
                    !video ||
                    video.readyState >= HTMLMediaElement.HAVE_FUTURE_DATA
                )
                    return;
                await new Promise<void>((resolve) => {
                    const timer = window.setTimeout(finish, 1500);
                    function finish(): void {
                        window.clearTimeout(timer);
                        video?.removeEventListener('playing', finish);
                        resolve();
                    }
                    video.addEventListener('playing', finish, { once: true });
                });
            });
        await scannerStart;
    } catch (exception) {
        error.value = cameraErrorMessage(exception);
    } finally {
        starting.value = false;
    }
});

async function shutdown(): Promise<void> {
    closed = true;
    // Keep the preview mounted through playback startup, without blocking on a permission prompt.
    await Promise.race([
        stopScanner(),
        new Promise<void>((resolve) => window.setTimeout(resolve, 500)),
    ]);
}

defineExpose({ shutdown });

onBeforeUnmount(() => {
    closed = true;
    void stopScanner();
});
</script>

<template>
    <div class="space-y-2">
        <div
            v-show="!error"
            class="relative mx-auto aspect-square w-full max-w-xs overflow-hidden rounded-xl bg-neutral-900"
        >
            <div
                :id="elementId"
                class="size-full [&_video]:size-full [&_video]:object-cover"
            />
            <p
                v-if="starting"
                class="absolute inset-0 grid place-items-center text-sm text-neutral-300"
            >
                Starting camera…
            </p>
        </div>
        <div v-if="error" class="space-y-3 text-sm">
            <p role="alert">{{ error }}</p>
            <p class="text-muted-foreground">
                A one-time code replaces the QR scan. You still need a camera
                for your photo.
            </p>
            <Button
                type="button"
                variant="outline"
                class="h-11 w-full"
                @click="emit('retry')"
                >Retry camera</Button
            >
        </div>
        <p v-else class="text-center text-xs text-muted-foreground">
            Point the camera at the workplace QR code.
        </p>
    </div>
</template>
