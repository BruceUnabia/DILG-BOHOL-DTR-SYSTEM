<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Briefcase,
    ChartNoAxesColumn,
    Cloud,
    Building2,
    ClipboardCheck,
    ClipboardPen,
    History,
    House,
    LayoutGrid,
    ListChecks,
    Map as MapIcon,
    KeyRound,
    ScrollText,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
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
import { index as workplaces } from '@/routes/admin/workplaces';
import {
    dailyTimeRecord as myDailyTimeRecord,
    history,
} from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';
import type { NavItem } from '@/types';

const page = usePage();
const isAdmin = computed(() => page.props.auth.isAdmin);
const isHumanResources = computed(() => page.props.auth.isHumanResources);
const isOfficeAdmin = computed(() => page.props.auth.isOfficeAdmin);
const isClusterHead = computed(() => page.props.auth.isClusterHead);

const monitoringItems = computed<NavItem[]>(() => [
    {
        title: 'Dashboard',
        href: adminDashboard(),
        icon: LayoutGrid,
        exact: true,
    },
    { title: 'Attendance', href: attendance(), icon: ListChecks },
    ...(isHumanResources.value
        ? [
              {
                  title: 'Employee Monitoring',
                  href: employeeMonitoring(),
                  icon: ChartNoAxesColumn,
              },
          ]
        : []),
    { title: 'Access Code Monitoring', href: codeMonitoring(), icon: KeyRound },
    { title: 'Geofence Map', href: adminMap(), icon: MapIcon },
]);

const requestItems = computed<NavItem[]>(() => [
    ...(isHumanResources.value || isClusterHead.value
        ? [{ title: 'Access codes', href: accessCodes(), icon: KeyRound }]
        : []),
    {
        title: 'Corrections',
        href: isHumanResources.value
            ? adminCorrections({ query: { review: 1 } })
            : adminCorrections(),
        icon: ClipboardCheck,
    },
    {
        title: 'Official Business',
        href: isHumanResources.value
            ? adminOutsideWork({ query: { status: 'awaiting', review: 1 } })
            : adminOutsideWork(),
        icon: Briefcase,
    },
]);

const setupItems = computed<NavItem[]>(() => [
    { title: 'Daily Time Record', href: dailyTimeRecord(), icon: ScrollText },
    ...(isHumanResources.value || isOfficeAdmin.value
        ? [{ title: 'Workplaces', href: workplaces(), icon: Building2 }]
        : []),
    { title: 'Accounts', href: employees(), icon: Users },
    ...(isHumanResources.value
        ? [{ title: 'Google Drive', href: googleDrive(), icon: Cloud }]
        : []),
    ...(!isOfficeAdmin.value
        ? [{ title: 'Audit Log', href: auditLogs(), icon: ScrollText }]
        : []),
]);

const employeeItems: NavItem[] = [
    { title: 'Attendance', href: dashboard(), icon: House },
    { title: 'History', href: history(), icon: History },
    { title: 'Daily Time Record', href: myDailyTimeRecord(), icon: ScrollText },
    { title: 'Official Business', href: outsideWork(), icon: Briefcase },
    { title: 'Corrections', href: corrections(), icon: ClipboardPen },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <template v-if="isAdmin">
                <NavMain
                    v-if="!isOfficeAdmin && !isClusterHead"
                    label="Monitoring"
                    :items="monitoringItems"
                />
                <NavMain label="Requests" :items="requestItems" />
                <NavMain
                    v-if="isClusterHead"
                    label="Workplace"
                    :items="[
                        { title: 'Users', href: clusterUsers(), icon: Users },
                        {
                            title: 'Workplace QR code',
                            href: workplaces(),
                            icon: Building2,
                        },
                    ]"
                />
                <NavMain v-else label="Records and setup" :items="setupItems" />
            </template>
            <NavMain v-else label="My attendance" :items="employeeItems" />
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
