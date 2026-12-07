<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { create, edit, index, qr } from '@/routes/admin/workplaces';
import type { Workplace } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Workplaces', href: index() }] },
});

defineProps<{ workplaces: Workplace[] }>();
const auth = usePage().props.auth;
</script>

<template>
    <Head title="Workplaces" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold tracking-tight">
                    {{
                        auth.isHumanResources
                            ? 'Workplaces & geofences'
                            : 'Workplaces'
                    }}
                </h1>
                <p
                    v-if="auth.isHumanResources"
                    class="text-sm text-muted-foreground"
                >
                    Attendance outside the radius is still accepted but flagged
                    red for review.
                </p>
            </div>
            <Button v-if="auth.isHumanResources" as-child
                ><Link :href="create()"><Plus /> New workplace</Link></Button
            >
        </div>

        <GeofenceMap
            v-if="auth.isHumanResources && workplaces.length"
            :workplaces="workplaces"
            height-class="h-72"
        />

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Name</th>
                        <template v-if="auth.isHumanResources">
                            <th class="px-3 py-2 font-medium">Coordinates</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Radius
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Max GPS accuracy
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Records
                            </th>
                        </template>
                        <th class="px-3 py-2 font-medium">Status</th>
                        <th class="px-3 py-2">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-if="workplaces.length === 0">
                        <td
                            :colspan="auth.isHumanResources ? 7 : 3"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No workplaces yet.
                        </td>
                    </tr>
                    <tr
                        v-for="workplace in workplaces"
                        :key="workplace.id"
                        class="hover:bg-muted/30"
                    >
                        <td class="px-3 py-2">
                            <div class="font-medium">{{ workplace.name }}</div>
                            <div
                                v-if="workplace.address"
                                class="text-xs text-muted-foreground"
                            >
                                {{ workplace.address }}
                            </div>
                        </td>
                        <template v-if="auth.isHumanResources">
                            <td class="px-3 py-2 font-mono text-xs">
                                {{ workplace.latitude }},
                                {{ workplace.longitude }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ workplace.geofence_radius_meters }} m
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                ±{{ workplace.max_gps_accuracy_meters }} m
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ workplace.attendance_records_count }}
                            </td>
                        </template>
                        <td class="px-3 py-2">
                            <StatusBadge
                                :tone="workplace.is_active ? 'green' : 'gray'"
                                :label="
                                    workplace.is_active ? 'Active' : 'Inactive'
                                "
                            />
                        </td>
                        <td class="px-3 py-2 text-right">
                            <Button variant="ghost" size="sm" as-child
                                ><a
                                    :href="
                                        qr.url({
                                            workplace: workplace.id,
                                            format: 'png',
                                        })
                                    "
                                    >QR PNG</a
                                ></Button
                            >
                            <Button variant="ghost" size="sm" as-child
                                ><a
                                    :href="
                                        qr.url({
                                            workplace: workplace.id,
                                            format: 'csv',
                                        })
                                    "
                                    >QR CSV</a
                                ></Button
                            >
                            <Button
                                v-if="auth.isHumanResources"
                                variant="ghost"
                                size="sm"
                                as-child
                                ><Link :href="edit(workplace.id)"
                                    >Edit</Link
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
