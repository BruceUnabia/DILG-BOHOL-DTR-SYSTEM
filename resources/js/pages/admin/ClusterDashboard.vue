<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Briefcase,
    ClipboardCheck,
    KeyRound,
    QrCode,
    Users,
} from '@lucide/vue';
import { useNotifications } from '@/composables/useNotifications';
import { dashboard } from '@/routes';
import { index as codes } from '@/routes/admin/access-codes';
import { index as corrections } from '@/routes/admin/corrections';
import { index as business } from '@/routes/admin/outside-work';
import { index as users } from '@/routes/admin/users';
import { show as workplacePage } from '@/routes/admin/workplaces';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});
defineProps<{ workplace: string | null }>();
const workplaceId = usePage().props.auth.clusterWorkplaceId;
const { countFor, loaded, failed, refresh } = useNotifications();
const queues = [
    {
        title: 'Access codes',
        icon: KeyRound,
        href: codes(),
        description: 'Issue or decline one-time codes.',
    },
    {
        title: 'Corrections',
        icon: ClipboardCheck,
        href: corrections({ query: { review: 1 } }),
        description: 'Review changes to attendance entries.',
    },
    {
        title: 'Official Business',
        icon: Briefcase,
        href: business({ query: { review: 1, status: 'awaiting' } }),
        description: 'Endorse for final HR approval or reject.',
    },
];
</script>
<template>
    <main class="mx-auto w-full max-w-6xl space-y-7 p-4 md:p-7">
        <Head title="Workplace dashboard" />
        <header class="space-y-1">
            <p class="text-sm text-muted-foreground">Cluster Head dashboard</p>
            <h1 class="text-2xl font-semibold tracking-tight wrap-anywhere">
                {{ workplace || 'No workplace assigned' }}
            </h1>
        </header>
        <p v-if="!workplaceId" role="status">
            Contact HR to assign your workplace.
        </p>
        <template v-else>
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Needs my review</h2>
                <p v-if="failed" role="alert" class="text-sm">
                    Counts unavailable.
                    <button class="min-h-11 underline" @click="refresh()">
                        Try again
                    </button>
                </p>
                <div class="grid gap-3 xl:grid-cols-3">
                    <Link
                        v-for="queue in queues"
                        :key="queue.title"
                        :href="queue.href"
                        class="group rounded-xl border bg-card p-4 hover:border-primary focus-visible:ring-2"
                    >
                        <div class="flex items-center gap-3">
                            <component
                                :is="queue.icon"
                                class="size-5 text-muted-foreground"
                            />
                            <h3 class="font-semibold">{{ queue.title }}</h3>
                            <ArrowRight class="ml-auto size-4" />
                        </div>
                        <p
                            class="mt-3 flex items-baseline gap-2 text-sm text-muted-foreground"
                            role="status"
                        >
                            <template v-if="loaded && !failed"
                                ><strong
                                    class="text-2xl text-foreground tabular-nums"
                                    >{{ countFor(queue.href) }}</strong
                                >
                                awaiting review</template
                            ><template v-else>{{
                                failed ? 'Open queue' : 'Loading requests...'
                            }}</template>
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ queue.description }}
                        </p>
                    </Link>
                </div>
            </section>
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Workplace</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Link
                        :href="users()"
                        class="flex items-center gap-3 rounded-xl border bg-card p-4 font-medium hover:border-primary"
                        ><Users class="size-5" />Find an employee<ArrowRight
                            class="ml-auto size-4"
                    /></Link>
                    <Link
                        :href="workplacePage(workplaceId)"
                        class="flex items-center gap-3 rounded-xl border bg-card p-4 font-medium hover:border-primary"
                        ><QrCode class="size-5" />Workplace QR code<ArrowRight
                            class="ml-auto size-4"
                    /></Link>
                </div></section
        ></template>
    </main>
</template>
