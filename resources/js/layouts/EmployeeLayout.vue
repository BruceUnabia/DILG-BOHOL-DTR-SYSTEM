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
        <header
            class="dilg-masthead sticky top-0 z-20 border-b bg-background/95 backdrop-blur"
        >
            <div
                class="mx-auto flex min-h-16 max-w-2xl items-center justify-between gap-3 px-4 lg:max-w-5xl"
            >
                <Link
                    :href="dashboard()"
                    class="flex items-center gap-2 font-semibold"
                >
                    <AppLogo v-if="dilgThemeEnabled" />
                    <template v-else>
                        <span
                            class="grid size-8 place-items-center rounded-md bg-primary text-primary-foreground"
                        >
                            <AppLogoIcon class="size-5 fill-current" />
                        </span>
                        <span>{{ page.props.name }}</span>
                    </template>
                </Link>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        class="flex min-h-11 max-w-[52%] min-w-0 flex-row-reverse items-center gap-2 rounded-md p-1 hover:bg-accent"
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
            class="mx-auto w-full max-w-2xl flex-1 px-4 pt-4 pb-[calc(6rem+env(safe-area-inset-bottom))] lg:max-w-5xl lg:pt-8"
        >
            <slot />
        </main>

        <nav
            class="fixed inset-x-0 bottom-0 z-20 border-t bg-card pb-[env(safe-area-inset-bottom)]"
        >
            <div
                class="mx-auto grid max-w-2xl grid-cols-5 gap-0.5 p-1 lg:max-w-5xl"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.title"
                    :href="tab.href"
                    class="dilg-employee-tab dilg-tab-motion flex min-h-14 flex-col items-center gap-1 rounded-lg px-0.5 py-2 text-center text-[11px] leading-tight font-medium"
                    :aria-label="
                        tab.title === 'DTR' ? 'Daily Time Record' : tab.title
                    "
                    :aria-current="isCurrentUrl(tab.href) ? 'page' : undefined"
                    :class="
                        isCurrentUrl(tab.href)
                            ? 'text-primary'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                >
                    <component :is="tab.icon" class="size-5" />
                    {{ tab.title }}
                </Link>
            </div>
        </nav>
        <Toaster />
    </div>
</template>
