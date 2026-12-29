import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        const url = data.requestUrl;
        toast[data.type](
            data.message,
            url
                ? {
                      duration: 9000,
                      action: {
                          label: 'View request',
                          onClick: () => router.get(url),
                      },
                  }
                : undefined,
        );
    });
}
