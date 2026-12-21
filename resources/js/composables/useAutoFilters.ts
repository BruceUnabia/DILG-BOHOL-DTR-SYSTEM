import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

type Filters = Record<string, string | number | null | undefined>;
type Options = {
    requireDates?: boolean;
    maxDays?: number;
    only?: string[];
};

function dateError(filters: Filters, options: Options): string {
    const { date_from: start, date_to: end } = filters;
    if (options.requireDates && 'month' in filters && !filters.month) {
        return 'Choose a reporting month.';
    }
    if (options.requireDates && 'date_from' in filters && (!start || !end)) {
        return 'Choose both a start and an end date.';
    }
    if (start && end) {
        if (end < start) {
            return 'The end date must be on or after the start date.';
        }
        const days =
            (Date.parse(String(end)) - Date.parse(String(start))) / 86400000;
        if (options.maxDays && days >= options.maxDays) {
            return `Choose a date range of up to ${options.maxDays} days.`;
        }
    }
    return '';
}

/** Selections take effect immediately. Only free-text search waits for typing to stop. */
export function useAutoFilters(
    url: string,
    filters: () => Filters | null,
    options: Options = {},
) {
    const busy = ref(false);
    const error = ref('');

    watch(filters, (next, previous, onCleanup) => {
        busy.value = false;
        error.value = next ? dateError(next, options) : '';
        if (!next || error.value) return;

        const query = Object.fromEntries(
            Object.entries(next).filter(
                ([key, value]) =>
                    key !== 'page' && value != null && value !== '',
            ),
        );
        let cancel: (() => void) | undefined;
        busy.value = true;
        function visit(): void {
            router.get(url, query, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: options.only ?? [],
                onCancelToken: (token) => {
                    cancel = () => token.cancel();
                },
                onError: (messages) => {
                    error.value = Object.values(messages)[0];
                },
                onFinish: () => {
                    cancel = undefined;
                    busy.value = false;
                },
            });
        }

        const typing =
            next.search &&
            next.search !== previous?.search &&
            Object.keys(next).every(
                (key) => key === 'search' || next[key] === previous?.[key],
            );
        if (typing) {
            const timer = setTimeout(() => {
                off();
                visit();
            }, 300);
            const off = router.on('before', () => {
                clearTimeout(timer);
                busy.value = false;
                off();
            });
            onCleanup(() => {
                clearTimeout(timer);
                off();
                cancel?.();
            });
        } else {
            onCleanup(() => cancel?.());
            visit();
        }
    });

    return { busy, error };
}
