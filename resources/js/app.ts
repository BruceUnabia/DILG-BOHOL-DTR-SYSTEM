import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import EmployeeLayout from '@/layouts/EmployeeLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { dilgThemeEnabled } from '@/lib/dilgTheme';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

if (typeof document !== 'undefined') {
    document.documentElement.classList.toggle('dilg-theme', dilgThemeEnabled);
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Form48Print':
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('employee/'):
                return EmployeeLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        router.on('error', () => {
            requestAnimationFrame(() => {
                const scope =
                    document.querySelector(
                        '[role="dialog"][data-state="open"]',
                    ) ?? document;
                const firstInvalid = Array.from(
                    scope.querySelectorAll<HTMLElement>(
                        'form [aria-invalid="true"]:not(:disabled)',
                    ),
                ).find((field) => field.getClientRects().length);
                firstInvalid?.focus();
            });
        });
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#57534e',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
