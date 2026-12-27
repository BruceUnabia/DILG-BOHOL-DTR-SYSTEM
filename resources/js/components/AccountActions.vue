<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    BellOff,
    CheckCheck,
    ChevronDown,
    ChevronRight,
} from '@lucide/vue';
import { computed } from 'vue';
import NotificationBadge from '@/components/NotificationBadge.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useNotifications } from '@/composables/useNotifications';

const page = usePage();
const user = computed(() => page.props.auth.user);
const headerUser = computed(() => ({
    ...user.value,
    name:
        (!page.props.auth.isAdmin &&
            (page.props.employee as { full_name?: string } | undefined)
                ?.full_name) ||
        user.value.name,
}));
const { items, total, markRead, refresh, failed, loaded } = useNotifications();
const hasUpdates = computed(() =>
    items.value.some((item) => item.unread && item.version !== null),
);
</script>

<template>
    <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
        <DropdownMenu
            @update:open="
                (open) => {
                    if (open) refresh();
                }
            "
        >
            <DropdownMenuTrigger
                class="relative grid size-11 place-items-center rounded-full hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-accent"
                :aria-label="
                    total
                        ? 'Notifications, ' + total + ' needing attention'
                        : 'Notifications'
                "
            >
                <Bell class="size-5" aria-hidden="true" />
                <NotificationBadge
                    :count="total"
                    class="absolute top-0 right-0 ring-2 ring-card"
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                :collision-padding="12"
                class="w-[min(23rem,calc(100vw-1.5rem))] rounded-xl p-2 shadow-lg"
            >
                <DropdownMenuLabel
                    class="flex items-center gap-2 px-3 py-2 text-base font-semibold"
                >
                    Notifications
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    v-if="failed"
                    class="min-h-11 cursor-pointer"
                    @select.prevent="refresh"
                >
                    Couldn’t refresh notifications. Try again
                </DropdownMenuItem>
                <p
                    v-else-if="!loaded"
                    class="p-4 text-sm text-muted-foreground"
                    role="status"
                >
                    Loading notifications…
                </p>
                <div
                    v-else-if="!items.length"
                    class="grid justify-items-center gap-2 p-6 text-sm text-muted-foreground"
                >
                    <BellOff class="size-6" aria-hidden="true" />No
                    notifications right now
                </div>
                <DropdownMenuItem
                    v-for="item in items"
                    :key="item.key"
                    as-child
                >
                    <Link
                        :href="item.href"
                        class="flex min-h-14 w-full cursor-pointer items-center gap-3 rounded-lg p-3"
                        @click="markRead(item.key)"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{
                                item.title
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                item.version === null
                                    ? 'Action needed'
                                    : item.unread
                                      ? 'New update'
                                      : 'Viewed'
                            }}</span>
                        </span>
                        <NotificationBadge
                            v-if="item.unread"
                            :count="item.count"
                        />
                        <span
                            :class="
                                item.unread
                                    ? 'sr-only'
                                    : 'text-xs text-muted-foreground'
                            "
                            >{{ item.count }}</span
                        >
                        <ChevronRight
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </DropdownMenuItem>
                <template v-if="hasUpdates">
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        class="min-h-11 cursor-pointer justify-center text-primary"
                        @select.prevent="markRead()"
                    >
                        <CheckCheck />Mark updates as read
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>
        <DropdownMenu>
            <DropdownMenuTrigger
                class="flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-full p-1 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring sm:rounded-lg sm:px-2 [&>div]:hidden xl:[&>div]:grid xl:[&>div]:max-w-32"
                aria-label="Account menu"
            >
                <UserInfo :user="headerUser" />
                <ChevronDown
                    class="hidden size-4 text-muted-foreground sm:block"
                    aria-hidden="true"
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                class="w-64"
                :collision-padding="12"
            >
                <UserMenuContent :user="user" />
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
