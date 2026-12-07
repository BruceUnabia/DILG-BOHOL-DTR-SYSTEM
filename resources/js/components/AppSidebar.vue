<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Briefcase,
    Building2,
    ClipboardCheck,
    ClipboardPen,
    HardDrive,
    History,
    House,
    Images,
    LayoutGrid,
    ListChecks,
    Map as MapIcon,
    QrCode,
    ScrollText,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { dashboard as adminDashboard, map as adminMap } from '@/routes/admin';
import { index as accessCodes } from '@/routes/admin/access-codes';
import { index as attendance } from '@/routes/admin/attendance';
import { index as auditLogs } from '@/routes/admin/audit-logs';
import { index as adminCorrections } from '@/routes/admin/corrections';
import { index as dailyTimeRecord } from '@/routes/admin/daily-time-record';
import { index as employees } from '@/routes/admin/employees';
import { show as googleDrive } from '@/routes/admin/google-drive';
import { index as adminOutsideWork } from '@/routes/admin/outside-work';
import { index as photos } from '@/routes/admin/photos';
import { index as workplaces } from '@/routes/admin/workplaces';
import { history } from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';
import type { NavItem } from '@/types';

const page = usePage();
const isAdmin = computed(() => page.props.auth.isAdmin);
const isHumanResources = computed(() => page.props.auth.isHumanResources);
const isOfficeAdmin = computed(() => page.props.auth.isOfficeAdmin);

const monitoringItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', href: adminDashboard(), icon: LayoutGrid },
    { title: 'Attendance', href: attendance(), icon: ListChecks },
    { title: 'Geofence Map', href: adminMap(), icon: MapIcon },
    ...(isHumanResources.value
        ? [{ title: 'Drive Uploads', href: photos(), icon: Images }]
        : []),
]);

const requestItems = computed<NavItem[]>(() => [
    { title: 'Corrections', href: adminCorrections(), icon: ClipboardCheck },
    { title: 'Official Business', href: adminOutsideWork(), icon: Briefcase },
    ...(isHumanResources.value || isOfficeAdmin.value
        ? [
              {
                  title: 'Daily Time Record',
                  href: dailyTimeRecord(),
                  icon: ScrollText,
              },
          ]
        : []),
]);

const setupItems = computed<NavItem[]>(() => [
    ...(isHumanResources.value || isOfficeAdmin.value
        ? [
              { title: 'Access Codes', href: accessCodes(), icon: QrCode },
              { title: 'Workplaces', href: workplaces(), icon: Building2 },
          ]
        : []),
    ...(isHumanResources.value
        ? [
              { title: 'Accounts', href: employees(), icon: Users },
              { title: 'Google Drive', href: googleDrive(), icon: HardDrive },
          ]
        : []),
    ...(!isOfficeAdmin.value
        ? [{ title: 'Audit Log', href: auditLogs(), icon: ScrollText }]
        : []),
]);

const employeeItems: NavItem[] = [
    { title: 'Attendance', href: dashboard(), icon: House },
    { title: 'History', href: history(), icon: History },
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
                    v-if="!isOfficeAdmin"
                    label="Monitoring"
                    :items="monitoringItems"
                />
                <NavMain label="Requests" :items="requestItems" />
                <NavMain label="Setup" :items="setupItems" />
            </template>
            <NavMain v-else label="My attendance" :items="employeeItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
