<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import NotificationBadge from '@/components/NotificationBadge.vue';
import { useNotifications } from '@/composables/useNotifications';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
    }>(),
    { label: 'Platform' },
);

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const { setOpenMobile } = useSidebar();
const { countFor } = useNotifications();
const links = computed(() =>
    props.items.map((item) => ({
        ...item,
        count: countFor(item.href),
        isActive: item.exact
            ? isCurrentUrl(item.href)
            : isCurrentOrParentUrl(item.activeHref ?? item.href),
    })),
);
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel class="group-data-[collapsible=icon]:hidden">{{
            label
        }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in links" :key="item.title">
                <SidebarMenuButton
                    as-child
                    class="h-auto min-h-11 hover:bg-muted"
                    :is-active="item.isActive"
                    :tooltip="item.title"
                >
                    <Link
                        :href="item.href"
                        :aria-label="
                            item.count
                                ? item.title +
                                  ', ' +
                                  item.count +
                                  ' needing attention'
                                : item.title
                        "
                        class="relative"
                        @success="setOpenMobile(false)"
                        :aria-current="item.isActive ? 'page' : undefined"
                    >
                        <component :is="item.icon" />
                        <span
                            class="min-w-0 leading-snug group-data-[collapsible=icon]:sr-only"
                            >{{ item.title }}</span
                        >
                        <NotificationBadge
                            :count="item.count"
                            class="ml-auto group-data-[collapsible=icon]:absolute group-data-[collapsible=icon]:top-0 group-data-[collapsible=icon]:right-0 group-data-[collapsible=icon]:h-3.5 group-data-[collapsible=icon]:min-w-3.5 group-data-[collapsible=icon]:px-0.5 group-data-[collapsible=icon]:text-[9px]"
                        />
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
