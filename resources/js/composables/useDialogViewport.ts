import { ref, watchEffect } from 'vue';
import type { Ref } from 'vue';

// Mobile keyboards can shrink the visual viewport without changing layout height.
export function useDialogViewport(open: Readonly<Ref<boolean>>, inset = '0px') {
    const style = ref<{ top: string; maxHeight: string }>();

    watchEffect((onCleanup) => {
        if (
            !open.value ||
            typeof window === 'undefined' ||
            !window.visualViewport
        ) {
            style.value = undefined;
            return;
        }

        const viewport = window.visualViewport;
        function fitDialog() {
            style.value =
                viewport.height < window.innerHeight && viewport.scale === 1
                    ? {
                          top: viewport.offsetTop + viewport.height / 2 + 'px',
                          maxHeight: `calc(${viewport.height}px - ${inset})`,
                      }
                    : undefined;
        }

        fitDialog();
        viewport.addEventListener('resize', fitDialog);
        viewport.addEventListener('scroll', fitDialog);
        onCleanup(() => {
            viewport.removeEventListener('resize', fitDialog);
            viewport.removeEventListener('scroll', fitDialog);
        });
    });

    return style;
}
