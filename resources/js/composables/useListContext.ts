import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

let position: { path: string; top: number } | undefined;

export function useListContext() {
    const page = usePage();
    const params = computed(() => new URLSearchParams(page.url.split('?')[1]));
    const detailOptions = computed(() => ({
        query: { list: params.value.toString() },
    }));
    const returnQuery = computed(() =>
        Object.fromEntries(new URLSearchParams(params.value.get('list') ?? '')),
    );
    function rememberPosition() {
        position = { path: page.url.split('?')[0], top: window.scrollY };
    }
    function restorePosition() {
        const saved = position;
        position = undefined;
        if (saved?.path === page.url.split('?')[0])
            requestAnimationFrame(() => window.scrollTo(0, saved.top));
    }
    return { detailOptions, returnQuery, rememberPosition, restorePosition };
}
