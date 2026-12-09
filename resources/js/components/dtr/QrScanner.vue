<script setup lang="ts">
import { Html5Qrcode } from 'html5-qrcode';
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';

const emit = defineEmits<{ decoded: [value: string] }>();

const elementId = `qr-reader-${useId()}`.replace(/[^a-zA-Z0-9-]/g, '');
const error = ref<string | null>(null);
const starting = ref(true);
let scanner: Html5Qrcode | null = null;
let handled = false;

async function stopScanner(): Promise<void> {
    if (scanner?.isScanning) {
        try {
            await scanner.stop();
        } catch {
            // Already stopped.
        }
    }
}

onMounted(async () => {
    if (!window.isSecureContext) {
        error.value =
            'The camera needs a secure (HTTPS) page. Enter a temporary access code below.';
        starting.value = false;

        return;
    }

    scanner = new Html5Qrcode(elementId, false);

    try {
        await scanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 240, height: 240 }, aspectRatio: 1 },
            async (decodedText) => {
                if (handled) {
                    return;
                }

                handled = true;
                await stopScanner();
                emit('decoded', decodedText);
            },
            undefined,
        );
    } catch (exception) {
        error.value =
            exception instanceof Error && exception.name === 'NotAllowedError'
                ? 'Camera permission was denied. Allow camera access or enter a temporary access code.'
                : 'Could not start the camera. Enter a temporary access code below.';
    } finally {
        starting.value = false;
    }
});

onBeforeUnmount(() => {
    void stopScanner();
});
</script>

<template>
    <div class="space-y-2">
        <div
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
        <p
            v-if="error"
            class="text-center text-sm text-amber-700 dark:text-amber-400"
        >
            {{ error }}
        </p>
        <p v-else class="text-center text-xs text-muted-foreground">
            Point the camera at the workplace QR code.
        </p>
    </div>
</template>
