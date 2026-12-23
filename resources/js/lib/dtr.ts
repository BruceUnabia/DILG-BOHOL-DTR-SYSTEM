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

export function formatBytes(bytes: number): string {
    return bytes >= 1_048_576
        ? `${(bytes / 1_048_576).toFixed(2)} MB`
        : `${Math.round(bytes / 1024)} KB`;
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

export type LocationResult =
    | { ok: true; latitude: number; longitude: number; accuracy: number }
    | { ok: false; error: string };

/**
 * Retry a slow or unavailable GPS fix using standard accuracy. Never rejects: a denied or failed
 * request resolves with an error message so attendance can still be recorded as UNVERIFIED.
 */
export function getCurrentLocation(
    timeoutMs = 20_000,
): Promise<LocationResult> {
    return new Promise((resolve) => {
        if (!('geolocation' in navigator)) {
            resolve({
                ok: false,
                error: 'Geolocation is not supported by this browser',
            });

            return;
        }

        if (!window.isSecureContext) {
            resolve({
                ok: false,
                error: 'Location requires HTTPS (insecure page)',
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
                        1: 'Location permission denied',
                        2: 'Location unavailable',
                        3: 'Location timed out. Check that precise location is enabled and move near a window',
                    };

                    resolve({
                        ok: false,
                        error: reasons[error.code] ?? error.message,
                    });
                },
                { enableHighAccuracy, timeout: timeoutMs, maximumAge: 0 },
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
