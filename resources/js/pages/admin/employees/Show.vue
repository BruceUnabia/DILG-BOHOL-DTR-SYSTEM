<script setup lang="ts">
import { useListContext } from '@/composables/useListContext';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Pencil } from '@lucide/vue';
import { computed } from 'vue';
import ProfileSectionHeading from '@/components/ProfileSectionHeading.vue';
import StatusBadge from '@/components/dtr/StatusBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/composables/useInitials';
import { index } from '@/routes/admin/employees';

const props = defineProps<{
    profile: {
        name: string;
        email: string | null;
        role: string;
        active: boolean;
        employee_code: string | null;
        position: string | null;
        department: string | null;
        workplace: string | null;
        picture: string | null;
    };
    editUrl: string | null;
    monitoringUrl: string | null;
    settingsUrl: string | null;
}>();

const { returnQuery, restorePosition } = useListContext();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Accounts', href: index() }] },
});

const { getInitials } = useInitials();
const employment = computed(() =>
    props.profile.employee_code
        ? [
              { label: 'Employee code', value: props.profile.employee_code },
              { label: 'Position', value: props.profile.position },
              { label: 'Department', value: props.profile.department },
          ]
        : [],
);
</script>

<template>
    <Head :title="profile.name" />
    <div class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
        <Link
            @success="restorePosition"
            :href="
                index({
                    query: {
                        tab: profile.employee_code ? 'employees' : 'staff',
                        ...returnQuery,
                    },
                })
            "
            class="inline-flex min-h-11 w-fit items-center gap-2 text-sm text-muted-foreground hover:text-primary"
        >
            <ArrowLeft class="size-4" /> Back to accounts
        </Link>
        <section class="overflow-hidden rounded-xl border bg-card">
            <header
                class="flex flex-wrap items-center justify-between gap-4 border-b px-5 py-4 sm:px-7"
            >
                <div class="min-w-0 flex-1 basis-44 space-y-2 wrap-anywhere">
                    <h1 class="text-2xl font-semibold sm:text-3xl">
                        {{ profile.name }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ profile.position || profile.role }}
                    </p>
                    <StatusBadge
                        :tone="profile.active ? 'green' : 'gray'"
                        :label="profile.active ? 'Active' : 'Inactive'"
                    />
                </div>
                <Button v-if="monitoringUrl" as-child>
                    <Link :href="monitoringUrl">View monitoring</Link>
                </Button>
                <Button
                    v-if="editUrl || settingsUrl"
                    variant="outline"
                    as-child
                >
                    <Link :href="editUrl ?? settingsUrl ?? index().url"
                        ><Pencil class="size-4" />
                        {{
                            editUrl ? 'Edit account' : 'Profile settings'
                        }}</Link
                    >
                </Button>
            </header>
            <div class="space-y-5 p-5 sm:p-7">
                <ProfileSectionHeading
                    >Employment information</ProfileSectionHeading
                >
                <div
                    class="grid gap-5 sm:grid-cols-[minmax(10rem,1fr)_minmax(0,2fr)]"
                >
                    <div class="flex flex-col items-center gap-2">
                        <Avatar
                            class="size-24 overflow-hidden rounded-full border bg-secondary sm:size-32"
                        >
                            <AvatarImage
                                v-if="profile.picture"
                                :src="profile.picture"
                                :alt="profile.name"
                                class="object-cover"
                            />
                            <AvatarFallback
                                class="text-3xl font-semibold text-primary"
                                >{{ getInitials(profile.name) }}</AvatarFallback
                            >
                        </Avatar>

                        <p class="text-sm text-muted-foreground">
                            Profile picture
                        </p>
                    </div>
                    <dl class="grid min-w-0 content-start gap-3">
                        <div
                            v-for="item in employment"
                            :key="item.label"
                            class="grid gap-1.5"
                        >
                            <dt class="text-sm font-medium">
                                {{ item.label }}
                            </dt>
                            <dd
                                class="rounded-md border border-input bg-muted/30 px-3 py-2.5 text-sm wrap-anywhere"
                            >
                                {{ item.value || 'Not assigned' }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <ProfileSectionHeading
                    >Personal information</ProfileSectionHeading
                >
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <dt class="text-sm font-medium">Full name</dt>
                        <dd
                            class="rounded-md border border-input bg-muted/30 px-3 py-2.5 text-sm wrap-anywhere"
                        >
                            {{ profile.name }}
                        </dd>
                    </div>
                    <div class="grid gap-1.5">
                        <dt class="text-sm font-medium">Email address</dt>
                        <dd
                            class="rounded-md border border-input bg-muted/30 px-3 py-2.5 text-sm wrap-anywhere"
                        >
                            {{ profile.email || 'Not provided' }}
                        </dd>
                    </div>
                </dl>
            </div>
        </section>
    </div>
</template>
