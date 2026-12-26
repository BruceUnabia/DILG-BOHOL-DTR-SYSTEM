<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Briefcase, ClipboardPen, FileText, History, House } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dilgThemeEnabled } from '@/lib/dilgTheme';
import { dashboard } from '@/routes';
import { dailyTimeRecord, history } from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';

const page = usePage();
const user = computed(() => page.props.auth.user);
const headerUser = computed(() => ({
    ...user.value,
    name:
        (page.props.employee as { full_name?: string } | undefined)
            ?.full_name || user.value.name,
}));
const { isCurrentUrl } = useCurrentUrl();

const tabs = [
    { title: 'Home', href: dashboard(), icon: House },
    { title: 'History', href: history(), icon: History },
    { title: 'DTR', href: dailyTimeRecord(), icon: FileText },
    { title: 'Official Business', href: outsideWork(), icon: Briefcase },
    { title: 'Corrections', href: corrections(), icon: ClipboardPen },
];
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background">
        <header class="dilg-masthead sticky top-0 z-20 border-b bg-card">
            <div
                class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-6 lg:min-h-20 lg:px-8"
            >
                <Link
                    :href="dashboard()"
                    class="flex min-w-0 items-center gap-2 font-semibold lg:shrink-0"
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
                        class="mx-auto grid max-w-3xl grid-cols-[1fr_1fr_1fr_1.15fr_1.35fr] gap-0.5 p-1 min-[400px]:grid-cols-5 lg:flex lg:gap-1 lg:p-0"
                    >
                        <Link
                            v-for="tab in tabs"
                            :key="tab.title"
                            :href="tab.href"
                            class="dilg-employee-tab dilg-tab-motion flex min-h-14 flex-col items-center gap-1 rounded-lg px-0.5 py-2 text-center text-[11px] leading-tight font-medium wrap-anywhere focus-visible:ring-2 focus-visible:ring-ring sm:text-xs lg:min-h-11 lg:flex-row lg:gap-2 lg:px-3 lg:text-sm"
                            :aria-label="
                                tab.title === 'DTR'
                                    ? 'Daily Time Record'
                                    : tab.title
                            "
                            :aria-current="
                                isCurrentUrl(tab.href) ? 'page' : undefined
                            "
                            :class="
                                isCurrentUrl(tab.href)
                                    ? 'bg-secondary text-primary'
                                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                            "
                        >
                            <component
                                :is="tab.icon"
                                class="size-5 lg:size-4"
                                aria-hidden="true"
                            />
                            {{ tab.title }}
                        </Link>
                    </div>
                </nav>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        class="flex min-h-11 max-w-[46%] min-w-0 flex-row-reverse items-center gap-2 rounded-md p-1 hover:bg-accent lg:max-w-48"
                        aria-label="Account menu"
                    >
                        <UserInfo :user="headerUser" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <main
            class="mx-auto w-full max-w-6xl flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))] sm:px-6 sm:pt-6 lg:p-8"
        >
            <slot />
        </main>

        <Toaster />
    </div>
</template>
