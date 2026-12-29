import { usePage } from '@inertiajs/vue3';

/**
 * Format server timestamps in the application's timezone (not the device's), so every
 * screen shows the same official time as the watermark and the database.
 */
function timezone(): string {
    try {
        return (usePage().props.timezone as string) || 'UTC';
    } catch {
        return 'UTC';
    }
}

function format(
    iso: string | null | undefined,
    options: Intl.DateTimeFormatOptions,
): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-PH', {
        timeZone: timezone(),
        ...options,
    }).format(new Date(iso));
}

export function formatDateTime(iso: string | null | undefined): string {
    return format(iso, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
    });
}

export function formatTime(iso: string | null | undefined): string {
    return format(iso, { hour: 'numeric', minute: '2-digit' });
}

export function formatDate(iso: string | null | undefined): string {
    return format(iso, {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

export function formatShortDate(iso: string | null | undefined): string {
    return format(iso, { month: 'short', day: 'numeric', year: 'numeric' });
}

/** Today's date (YYYY-MM-DD) in the application timezone, for filter links. */
export function todayDate(date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: timezone() }).format(
        date,
    );
}

export function formatMeters(meters: number | null | undefined): string {
    if (meters === null || meters === undefined) {
        return '—';
    }

    return meters >= 1000
        ? `${(meters / 1000).toFixed(2)} km`
        : `${Math.round(meters)} m`;
}

const DEVICE_KEY = 'dtr_device_id';

/**
 * A random ID this browser keeps so administrators can tell devices apart.
 * It is a reference only, not a security control.
 */
export function deviceId(): string | null {
    try {
        let id = window.localStorage.getItem(DEVICE_KEY);

        if (!id && typeof crypto.randomUUID === 'function') {
            id = crypto.randomUUID();
            window.localStorage.setItem(DEVICE_KEY, id);
        }

        return id;
    } catch {
        return null;
    }
}

export function cameraErrorMessage(error: unknown): string {
    // QR libraries may wrap a browser exception in a string.
    const reason = String(error);
    if (
        /NotAllowedError|PermissionDeniedError|permission denied/i.test(reason)
    ) {
        return 'Camera access is blocked. Allow camera access for this site in your browser and device settings, then retry.';
    }
    if (/NotReadableError|TrackStartError|AbortError/i.test(reason)) {
        return 'Camera unavailable. Close other apps or tabs using the camera, then retry.';
    }
    if (/NotFoundError|OverconstrainedError/i.test(reason)) {
        return 'No compatible camera found. Connect a camera or use a device with a camera.';
    }
    return 'Could not open the camera. Retry or open this page in Chrome or Safari.';
}

export function cameraAvailabilityError(): string | null {
    if (!window.isSecureContext)
        return 'Open the secure HTTPS version of this page to use the camera.';
    if (!navigator.mediaDevices?.getUserMedia)
        return 'Open this page in a browser with camera support, such as Chrome or Safari.';
    return null;
}

export type LocationResult =
    | { ok: true; latitude: number; longitude: number; accuracy: number }
    | { ok: false; error: string };

/**
 * Retry a slow or unavailable GPS fix using standard accuracy. Never rejects: a denied or failed
 * request resolves with an error message so attendance can still be recorded as UNVERIFIED.
 */
export function getCurrentLocation(
    timeoutMs = 20_000,
    fallbackTimeoutMs = timeoutMs,
): Promise<LocationResult> {
    return new Promise((resolve) => {
        if (!navigator.geolocation) {
            resolve({
                ok: false,
                error: 'Open this page in a browser that supports location',
            });

            return;
        }

        if (!window.isSecureContext) {
            resolve({
                ok: false,
                error: 'Open the secure HTTPS version of this page to use location',
            });

            return;
        }

        function locate(enableHighAccuracy: boolean): void {
            navigator.geolocation.getCurrentPosition(
                (position) =>
                    resolve({
                        ok: true,
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy: position.coords.accuracy,
                    }),
                (error) => {
                    if (
                        enableHighAccuracy &&
                        (error.code === 2 || error.code === 3)
                    ) {
                        locate(false);
                        return;
                    }
                    const reasons: Record<number, string> = {
                        1: 'Location permission denied. Allow location for both the browser and this site',
                        2: 'Location unavailable. Turn on device location and try again',
                        3: 'Location timed out. Check that precise location is enabled and move near a window',
                    };

                    resolve({
                        ok: false,
                        error:
                            reasons[error.code] ??
                            'Could not read your location. Check your device settings and retry',
                    });
                },
                {
                    enableHighAccuracy,
                    timeout: enableHighAccuracy ? timeoutMs : fallbackTimeoutMs,
                    maximumAge: 0,
                },
            );
        }
        locate(true);
    });
}

/**
 * Downscale and re-encode a camera frame as JPEG before upload. The server re-processes it
 * anyway; this only keeps uploads small on mobile data.
 */
export function canvasToJpeg(
    source: HTMLVideoElement,
    maxDimension = 1600,
    quality = 0.85,
): Promise<Blob> {
    const scale = Math.min(
        1,
        maxDimension / Math.max(source.videoWidth, source.videoHeight),
    );
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(source.videoWidth * scale);
    canvas.height = Math.round(source.videoHeight * scale);
    canvas
        .getContext('2d')
        ?.drawImage(source, 0, 0, canvas.width, canvas.height);

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) =>
                blob
                    ? resolve(blob)
                    : reject(new Error('Could not capture the photo')),
            'image/jpeg',
            quality,
        );
    });
}
