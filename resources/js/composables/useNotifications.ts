import { router, useHttp, usePage } from '@inertiajs/vue3';
import { useIntervalFn, useStorage } from '@vueuse/core';
import { computed, inject, onMounted, onUnmounted, provide, ref } from 'vue';
import type { InjectionKey } from 'vue';
import { toUrl } from '@/lib/utils';
import { notifications } from '@/routes';
import type { NavItem } from '@/types';

type Notice = {
    title: string;
    href: string;
    count: number;
    version: string | null;
};
type Feed = Record<string, Notice>;

const notificationKey: InjectionKey<ReturnType<typeof createNotifications>> =
    Symbol('notifications');

function createNotifications() {
    const page = usePage();
    const feed = ref<Feed>({});
    const failed = ref(false);
    const loaded = ref(false);
    const http = useHttp<Record<string, never>, Feed>({});
    const seen = useStorage<Record<string, string>>(
        () => 'dtr-notifications-' + page.props.auth.user?.id,
        {},
        undefined,
        { writeDefaults: false },
    );
    const items = computed(() =>
        Object.entries(feed.value).map(([key, item]) => ({
            ...item,
            key,
            unread: item.version === null || seen.value[key] !== item.version,
        })),
    );
    const unread = computed(() => items.value.filter((item) => item.unread));
    const total = computed(() =>
        unread.value.reduce((sum, item) => sum + item.count, 0),
    );

    function countFor(href: NavItem['href']) {
        const path = toUrl(href).split('?')[0];
        return unread.value.reduce(
            (sum, item) =>
                item.href.split('?')[0] === path ? sum + item.count : sum,
            0,
        );
    }

    function markRead(key?: string) {
        for (const item of unread.value) {
            if (item.version !== null && (!key || item.key === key)) {
                seen.value[item.key] = item.version;
            }
        }
    }

    async function refresh() {
        if (http.processing || document.hidden) return;
        try {
            const result = await http.submit(notifications());
            if (!result || typeof result !== 'object') throw new Error();
            feed.value = result;
            failed.value = false;
            loaded.value = true;
        } catch {
            failed.value = true;
        }
    }

    const { resume } = useIntervalFn(refresh, 60000, { immediate: false });
    let unsubscribe: (() => void) | undefined;
    onMounted(() => {
        void refresh();
        resume();
        document.addEventListener('visibilitychange', refresh);
        unsubscribe = router.on('success', (event) => {
            const nextUser = event.detail.page.props.auth?.user;
            if (nextUser && nextUser.id === page.props.auth.user?.id) {
                void refresh();
            }
        });
    });
    onUnmounted(() => {
        unsubscribe?.();
        document.removeEventListener('visibilitychange', refresh);
    });

    return { items, total, countFor, markRead, refresh, failed, loaded };
}

export function provideNotifications() {
    const state = createNotifications();
    provide(notificationKey, state);
    return state;
}

export function useNotifications() {
    const state = inject(notificationKey);
    if (!state) throw new Error('Notifications require a signed-in layout.');
    return state;
}
