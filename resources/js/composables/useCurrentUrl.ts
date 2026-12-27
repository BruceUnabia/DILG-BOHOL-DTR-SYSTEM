import type { InertiaLinkProps } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toUrl } from '@/lib/utils';

export type UseCurrentUrlReturn = {
    isCurrentUrl: (
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        currentUrl?: string,
        startsWith?: boolean,
    ) => boolean;
    isCurrentOrParentUrl: (
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        currentUrl?: string,
    ) => boolean;
};

function pathOf(url: string): string {
    return new URL(url, 'http://localhost').pathname.replace(/\/+$/, '') || '/';
}

export function useCurrentUrl(): UseCurrentUrlReturn {
    const page = usePage();
    const currentUrlReactive = computed(() => pathOf(page.url));

    function isCurrentUrl(
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        currentUrl?: string,
        startsWith: boolean = false,
    ) {
        try {
            const current =
                currentUrl === undefined
                    ? currentUrlReactive.value
                    : pathOf(currentUrl);
            const target = pathOf(toUrl(urlToCheck));

            return (
                current === target ||
                (startsWith &&
                    target !== '/' &&
                    current.startsWith(target + '/'))
            );
        } catch {
            return false;
        }
    }

    function isCurrentOrParentUrl(
        urlToCheck: NonNullable<InertiaLinkProps['href']>,
        currentUrl?: string,
    ) {
        return isCurrentUrl(urlToCheck, currentUrl, true);
    }

    return {
        isCurrentUrl,
        isCurrentOrParentUrl,
    };
}
