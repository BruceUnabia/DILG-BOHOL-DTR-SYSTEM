<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useResizeObserver } from '@vueuse/core';
import {
    Briefcase,
    ChartNoAxesColumn,
    Cloud,
    Building2,
    ClipboardCheck,
    LayoutGrid,
    ListChecks,
    Map as MapIcon,
    KeyRound,
    QrCode,
    ScrollText,
    Users,
    X,
} from '@lucide/vue';
import { computed, useTemplateRef, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { employeeTabs } from '@/lib/employeeNavigation';
import { dashboard } from '@/routes';
import { dashboard as adminDashboard, map as adminMap } from '@/routes/admin';
import { index as accessCodes } from '@/routes/admin/access-codes';
import { index as codeMonitoring } from '@/routes/admin/access-code-monitoring';
import { index as attendance } from '@/routes/admin/attendance';
import { index as auditLogs } from '@/routes/admin/audit-logs';
import { index as adminCorrections } from '@/routes/admin/corrections';
import { index as dailyTimeRecord } from '@/routes/admin/daily-time-record';
import { index as employees } from '@/routes/admin/employees';
import { index as clusterUsers } from '@/routes/admin/users';
import { index as employeeMonitoring } from '@/routes/admin/employee-monitoring';
import { index as googleDrive } from '@/routes/admin/google-drive';
import { index as adminOutsideWork } from '@/routes/admin/outside-work';
import {
    index as workplaces,
    show as workplace,
} from '@/routes/admin/workplaces';
import type { NavItem } from '@/types';

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();
const navigation = useTemplateRef('navigation');

function revealActiveLink() {
    navigation.value
        ?.querySelector('[aria-current="page"]')
        ?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

useResizeObserver(navigation, revealActiveLink);
watch(() => page.url, revealActiveLink, { flush: 'post' });
const isAdmin = computed(() => page.props.auth.isAdmin);
const isHumanResources = computed(() => page.props.auth.isHumanResources);
const isOfficeAdmin = computed(() => page.props.auth.isOfficeAdmin);
const isClusterHead = computed(() => page.props.auth.isClusterHead);

const dashboardItem = {
    title: 'Dashboard',
    href: adminDashboard(),
    icon: LayoutGrid,
    exact: true,
};
const attendanceItem = {
    title: 'Attendance Records',
    href: attendance(),
    icon: ListChecks,
};
const dtrItem = {
    title: 'Daily Time Record',
    href: dailyTimeRecord(),
    icon: ScrollText,
};
const mapItem = { title: 'Geofence Map', href: adminMap(), icon: MapIcon };
const codeMonitoringItem = {
    title: 'Access Code Monitoring',
    href: codeMonitoring(),
    icon: KeyRound,
};
const accountsItem = { title: 'Accounts', href: employees(), icon: Users };
const workplacesItem = {
    title: 'Workplaces',
    href: workplaces(),
    icon: Building2,
};
const auditItem = { title: 'Audit Log', href: auditLogs(), icon: ScrollText };

const hrAttendanceItems: NavItem[] = [
    attendanceItem,
    dtrItem,
    {
        title: 'Employee Monitoring',
        href: employeeMonitoring(),
        icon: ChartNoAxesColumn,
    },
    mapItem,
];
const hrSystemItems: NavItem[] = [
    codeMonitoringItem,
    { title: 'Google Drive', href: googleDrive(), icon: Cloud },
    auditItem,
];

const requestItems = computed<NavItem[]>(() => [
    ...(isHumanResources.value || isClusterHead.value
        ? [
              {
                  title: 'Access Codes',
                  href: accessCodes(),
                  icon: KeyRound,
              },
          ]
        : []),
    {
        title: 'Corrections',
        href:
            isHumanResources.value || isClusterHead.value || isOfficeAdmin.value
                ? adminCorrections({ query: { review: 1 } })
                : adminCorrections(),
        icon: ClipboardCheck,
    },
    {
        title: 'Official Business',
        href:
            isHumanResources.value || isClusterHead.value || isOfficeAdmin.value
                ? adminOutsideWork({ query: { status: 'awaiting', review: 1 } })
                : adminOutsideWork(),
        icon: Briefcase,
    },
]);

const setupItems = computed<NavItem[]>(() =>
    isOfficeAdmin.value
        ? [dtrItem, workplacesItem, accountsItem]
        : [dtrItem, accountsItem, auditItem],
);

const clusterItems = computed<NavItem[]>(() => {
    const workplaceId = page.props.auth.clusterWorkplaceId;
    return [
        { title: 'Users', href: clusterUsers(), icon: Users },
        {
            title: 'Workplace QR code',
            href: workplaceId ? workplace(workplaceId) : workplaces(),
            activeHref: workplaces(),
            icon: QrCode,
        },
    ];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="flex-row items-center">
            <SidebarMenu class="min-w-0 flex-1">
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link
                            :href="dashboard()"
                            @success="setOpenMobile(false)"
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <button
                v-if="isMobile"
                type="button"
                class="grid size-11 shrink-0 place-items-center rounded-lg hover:bg-muted"
                aria-label="Close navigation"
                @click="setOpenMobile(false)"
            >
                <X class="size-5" aria-hidden="true" />
            </button>
        </SidebarHeader>

        <SidebarContent
            class="overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto"
        >
            <nav ref="navigation" aria-label="Main" class="flex flex-col gap-2">
                <template v-if="isAdmin">
                    <template v-if="isHumanResources">
                        <NavMain label="Overview" :items="[dashboardItem]" />
                        <NavMain
                            label="Attendance"
                            :items="hrAttendanceItems"
                        />
                    </template>
                    <NavMain
                        v-else-if="!isOfficeAdmin && !isClusterHead"
                        label="Monitoring"
                        :items="[
                            dashboardItem,
                            attendanceItem,
                            codeMonitoringItem,
                            mapItem,
                        ]"
                    />
                    <NavMain
                        v-if="isClusterHead"
                        label="Overview"
                        :items="[{ ...dashboardItem, href: dashboard() }]"
                    />
                    <NavMain label="Requests" :items="requestItems" />
                    <template v-if="isHumanResources">
                        <NavMain
                            label="Management"
                            :items="[accountsItem, workplacesItem]"
                        />
                        <NavMain label="System" :items="hrSystemItems" />
                    </template>
                    <NavMain
                        v-else-if="isClusterHead"
                        label="Workplace"
                        :items="clusterItems"
                    />
                    <NavMain
                        v-else
                        label="Records and setup"
                        :items="setupItems"
                    />
                </template>
                <NavMain v-else label="My attendance" :items="employeeTabs" />
            </nav>
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
