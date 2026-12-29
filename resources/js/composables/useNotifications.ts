import { router, useHttp, usePage } from '@inertiajs/vue3';
import { useIntervalFn } from '@vueuse/core';
import { computed, inject, onMounted, onUnmounted, provide, ref } from 'vue';
import type { InjectionKey } from 'vue';
import { toUrl } from '@/lib/utils';
import { notifications } from '@/routes';
import { read } from '@/routes/notifications';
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
    const receipts = useHttp<{ versions: Record<string, string> }, Feed>({
        versions: {},
    });
    const saving = computed(() => receipts.processing);
    let revision = 0;
    let queuedRefresh = false;
    const items = computed(() =>
        Object.entries(feed.value).map(([key, item]) => ({
            ...item,
            key,
            unread: item.count > 0,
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

    async function markRead(snapshot?: Notice & { key: string }) {
        const versions: Record<string, string> = {};
        for (const item of snapshot ? [snapshot] : unread.value) {
            if (item.version) versions[item.key] = item.version;
        }
        if (!Object.keys(versions).length || saving.value) return;
        revision++;
        receipts.versions = versions;
        try {
            feed.value = await receipts.submit(read());
            failed.value = false;
        } catch {
            failed.value = true;
        } finally {
            if (queuedRefresh) void refresh();
        }
    }

    async function refresh() {
        if (document.hidden) return;
        if (http.processing || saving.value) {
            queuedRefresh = true;
            return;
        }
        queuedRefresh = false;
        const current = revision;
        try {
            const result = await http.submit(notifications());
            if (current !== revision) return;
            if (!result || typeof result !== 'object') throw new Error();
            feed.value = result;
            failed.value = false;
            loaded.value = true;
        } catch {
            if (current === revision) failed.value = true;
        } finally {
            if (queuedRefresh && !saving.value) void refresh();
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

    return {
        items,
        total,
        countFor,
        markRead,
        refresh,
        failed,
        loaded,
        saving,
    };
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
