import { expect, test, vi } from 'vite-plus/test';
import { useCurrentUrl } from '../../resources/js/composables/useCurrentUrl';

const page = vi.hoisted(() => ({
    url: '/admin/employee-monitoring/14?direction=asc&month=2026-12&page=1&sort=full_name',
}));
vi.mock('@inertiajs/vue3', () => ({ usePage: () => page }));

const { isCurrentOrParentUrl, isCurrentUrl } = useCurrentUrl();

test('filtered employee details keep the monitoring section active', () => {
    expect(
        isCurrentOrParentUrl({
            url: '/admin/employee-monitoring',
            method: 'get',
        }),
    ).toBe(true);
    expect(isCurrentUrl('/admin')).toBe(false);
    expect(isCurrentOrParentUrl('/admin/employees')).toBe(false);
});

test.each([
    ['/admin/attendance', '/admin/attendance/25'],
    [
        '/admin/access-code-monitoring',
        '/admin/access-code-monitoring/3?tab=used',
    ],
    ['/admin/access-codes', '/admin/access-codes/1'],
    ['/admin/employees', '/admin/employees/accounts/15'],
    ['/admin/workplaces', '/admin/workplaces/4/edit'],
    ['/attendance/history', '/attendance/history?month=2026-12'],
    ['/settings/profile', '/settings/profile/'],
])('%s stays active at %s', (section, url) => {
    expect(isCurrentOrParentUrl(section, url)).toBe(true);
});

test('only complete path segments match, and dashboard stays exact', () => {
    expect(isCurrentOrParentUrl('/admin/users', '/admin/users-archive')).toBe(
        false,
    );
    expect(isCurrentOrParentUrl('/', '/admin')).toBe(false);
    expect(isCurrentUrl('/admin', '/admin/attendance')).toBe(false);
    expect(isCurrentUrl('/admin', '/admin/?date=today')).toBe(true);
});
