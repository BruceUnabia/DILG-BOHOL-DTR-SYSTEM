import { afterEach, expect, test, vi } from 'vite-plus/test';
import { effectScope, nextTick, reactive } from 'vue';
import { useAutoFilters } from '../../resources/js/composables/useAutoFilters';

const get = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/vue3', () => ({
    router: { get, on: vi.fn(() => () => {}) },
}));

afterEach(() => {
    vi.useRealTimers();
    vi.clearAllMocks();
});

test('a selection immediately includes pending search text and drops pagination and cleared fields', async () => {
    vi.useFakeTimers();
    const form = reactive({
        search: '',
        status: '',
        page: 3,
        sort: 'created_at',
    });
    useAutoFilters('/requests', () => ({ ...form }));
    form.search = 'Lina';
    await nextTick();
    expect(get).not.toHaveBeenCalled();

    form.status = 'used';
    await nextTick();
    expect(get).toHaveBeenCalledWith(
        '/requests',
        { search: 'Lina', status: 'used', sort: 'created_at' },
        expect.objectContaining({
            replace: true,
            preserveState: true,
            preserveScroll: true,
        }),
    );
    form.status = '';
    await nextTick();
    vi.runAllTimers();
    expect(get).toHaveBeenCalledTimes(2);
    expect(get).toHaveBeenLastCalledWith(
        '/requests',
        { search: 'Lina', sort: 'created_at' },
        expect.anything(),
    );
});

test('typing sends only the last term and leaving the page cancels pending search', async () => {
    vi.useFakeTimers();
    const scope = effectScope();
    const form = reactive({ search: '' });
    scope.run(() => useAutoFilters('/records', () => ({ ...form })));

    for (const term of ['L', 'Li', 'Lina']) {
        form.search = term;
        await nextTick();
        vi.advanceTimersByTime(80);
    }
    vi.runAllTimers();
    expect(get).toHaveBeenCalledExactlyOnceWith(
        '/records',
        { search: 'Lina' },
        expect.anything(),
    );
    form.search = 'Lina R';
    await nextTick();
    scope.stop();
    vi.runAllTimers();
    expect(get).toHaveBeenCalledOnce();
});

test('a report waits for both dates in order and accepts exactly 31 days', async () => {
    const form = reactive({ date_from: '2026-11-01', date_to: '2026-11-15' });
    const { error } = useAutoFilters('/records', () => ({ ...form }), {
        requireDates: true,
        maxDays: 31,
    });

    for (const end of ['', '2026-10-31', '2026-12-02']) {
        form.date_to = end;
        await nextTick();
        expect(error.value).toBeTruthy();
        expect(get).not.toHaveBeenCalled();
    }
    form.date_to = '2026-12-01';
    await nextTick();
    expect(error.value).toBe('');
    expect(get).toHaveBeenCalledExactlyOnceWith(
        '/records',
        { date_from: '2026-11-01', date_to: '2026-12-01' },
        expect.anything(),
    );
});

test('failed filters retry the current selection and ignore late callbacks', async () => {
    const form = reactive({ status: '', sort: 'name' });
    const { busy, error, retryable, retry } = useAutoFilters(
        '/records',
        () => ({ ...form }),
    );
    form.status = 'approved';
    await nextTick();
    const first = get.mock.calls[0][2];
    first.onNetworkError();
    first.onFinish();
    expect(error.value).toBeTruthy();
    expect(retryable.value).toBe(true);
    retry();
    await nextTick();
    expect(get).toHaveBeenLastCalledWith(
        '/records',
        { status: 'approved', sort: 'name' },
        expect.anything(),
    );
    first.onHttpException();
    first.onFinish();
    expect(busy.value).toBe(true);
    expect(error.value).toBe('');
    get.mock.calls[1][2].onFinish();
    expect(busy.value).toBe(false);
    expect(retryable.value).toBe(false);
});
