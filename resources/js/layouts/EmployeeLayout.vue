<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountActions from '@/components/AccountActions.vue';
import NotificationBadge from '@/components/NotificationBadge.vue';
import { provideNotifications } from '@/composables/useNotifications';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dilgThemeEnabled } from '@/lib/dilgTheme';
import { employeeTabs } from '@/lib/employeeNavigation';
import { dashboard } from '@/routes';

const page = usePage();
const { countFor } = provideNotifications();
const { isCurrentOrParentUrl } = useCurrentUrl();

const tabs = computed(() =>
    employeeTabs.map((tab) => ({
        ...tab,
        count: countFor(tab.href),
        active: isCurrentOrParentUrl(tab.href),
    })),
);
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <a href="#main-content" class="dtr-skip-link">Skip to content</a>
        <header class="dilg-masthead sticky top-0 z-20 border-b bg-card">
            <div
                class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-2 px-4 sm:px-6 lg:min-h-20 lg:px-8"
            >
                <Link
                    :href="dashboard()"
                    class="flex min-h-11 min-w-0 items-center gap-2 font-semibold"
                >
                    <AppLogo v-if="dilgThemeEnabled" />
                    <template v-else>
                        <span
                            class="grid size-8 place-items-center rounded-md bg-primary text-primary-foreground"
                        >
                            <AppLogoIcon class="size-5 fill-current" />
                        </span>
                        <span class="truncate lg:max-w-40">{{
                            page.props.name
                        }}</span>
                    </template>
                </Link>
                <nav
                    aria-label="Employee"
                    class="fixed inset-x-0 bottom-0 z-20 border-t bg-card pb-[env(safe-area-inset-bottom)] lg:static lg:shrink-0 lg:border-0 lg:bg-transparent lg:pb-0"
                >
                    <div
                        class="mx-auto grid max-w-3xl grid-cols-[1fr_1fr_0.85fr_1.2fr_1.45fr] gap-0.5 p-1 min-[400px]:grid-cols-5 lg:flex lg:gap-1 lg:p-0"
                    >
                        <Link
                            v-for="tab in tabs"
                            :key="tab.title"
                            :href="tab.href"
                            class="dilg-employee-tab dilg-tab-motion relative flex min-h-14 flex-col items-center gap-1 rounded-lg px-0.5 py-2 text-center text-xs leading-tight focus-visible:ring-2 focus-visible:ring-ring lg:min-h-11 lg:flex-row lg:gap-2 lg:px-2 lg:text-sm xl:px-3"
                            :aria-label="
                                (tab.title === 'DTR'
                                    ? 'Daily Time Record'
                                    : tab.title) +
                                (tab.count
                                    ? ', ' + tab.count + ' needing attention'
                                    : '')
                            "
                            :aria-current="tab.active ? 'page' : undefined"
                            :class="
                                tab.active
                                    ? 'bg-secondary font-semibold text-primary'
                                    : 'font-medium text-muted-foreground hover:bg-muted hover:text-foreground'
                            "
                        >
                            <component
                                :is="tab.icon"
                                class="size-5 shrink-0 lg:size-4"
                                :class="{
                                    'max-lg:-translate-x-1.5': tab.count,
                                }"
                                aria-hidden="true"
                            />
                            <span>{{ tab.title }}</span>
                            <NotificationBadge
                                :count="tab.count"
                                class="absolute top-0.5 left-[calc(50%+1px)] max-lg:px-0.5 max-lg:text-[10px] lg:static"
                            />
                        </Link>
                    </div>
                </nav>
                <AccountActions />
            </div>
        </header>

        <main
            id="main-content"
            tabindex="-1"
            class="dtr-workspace mx-auto w-full max-w-6xl flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))] sm:px-6 sm:pt-6 lg:p-8"
        >
            <slot />
        </main>

        <Toaster />
    </div>
</template>
