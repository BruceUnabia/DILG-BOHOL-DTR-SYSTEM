<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { index as googleDrive } from '@/routes/admin/google-drive';
import NotificationBadge from '@/components/NotificationBadge.vue';
import { useNotifications } from '@/composables/useNotifications';

import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const useAdminLayout = usePage().props.auth.isAdmin;
const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: editProfile(),
    },
    {
        title: 'Security',
        href: editSecurity(),
    },
    {
        title: 'Appearance',
        href: editAppearance(),
    },
];

if (usePage().props.auth.isHumanResources) {
    sidebarNavItems.push({ title: 'Google Drive', href: googleDrive() });
}

const { countFor } = useNotifications();
const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div
        class="mx-auto w-full max-w-6xl"
        :class="{ 'p-4 md:p-6': useAdminLayout }"
    >
        <header class="mb-5 space-y-1">
            <p class="text-2xl font-semibold tracking-tight">Settings</p>
            <p class="text-sm text-muted-foreground">
                Manage your profile, security and appearance.
            </p>
        </header>

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48 lg:shrink-0">
                <nav
                    class="grid gap-1 rounded-lg bg-muted p-1 lg:flex lg:flex-col lg:bg-transparent lg:p-0"
                    :class="
                        sidebarNavItems.length === 3
                            ? 'grid-cols-3'
                            : 'grid-cols-2'
                    "
                    aria-label="Settings"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'min-h-11 w-full min-w-0 px-1 text-xs hover:bg-muted sm:text-sm lg:justify-start lg:px-3',
                            {
                                'bg-card font-semibold text-primary shadow-xs hover:bg-card lg:bg-secondary':
                                    isCurrentOrParentUrl(item.href),
                            },
                        ]"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isCurrentOrParentUrl(item.href)
                                    ? 'page'
                                    : undefined
                            "
                        >
                            {{ item.title }}
                            <NotificationBadge
                                class="ml-auto"
                                :count="countFor(item.href)"
                            />
                            <span v-if="countFor(item.href)" class="sr-only"
                                >{{ countFor(item.href) }} needing
                                attention</span
                            >
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div
                class="min-w-0 flex-1"
                :class="{
                    'md:max-w-2xl': !isCurrentOrParentUrl(editProfile()),
                }"
            >
                <section
                    class="space-y-8"
                    :class="
                        isCurrentOrParentUrl(editProfile())
                            ? 'max-w-4xl'
                            : 'max-w-xl'
                    "
                >
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
