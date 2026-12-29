<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Briefcase, ClipboardCheck, ScanLine } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

const page = usePage();
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <Head title="Daily Time Record | DILG Bohol" />

        <header class="dilg-masthead border-b bg-card">
            <div
                class="mx-auto flex min-h-16 max-w-5xl items-center px-5 sm:px-9"
            >
                <AppLogo />
            </div>
        </header>

        <main
            class="mx-auto flex w-full max-w-5xl flex-1 items-center px-5 py-8 sm:px-9 sm:py-12 lg:py-12"
        >
            <section
                class="dilg-brand-panel relative isolate grid w-full overflow-hidden rounded-xl border border-transparent lg:grid-cols-[1.25fr_1fr]"
            >
                <div
                    class="relative px-6 pt-10 pb-7 sm:px-11 sm:py-14 lg:py-20"
                >
                    <p
                        class="mb-4 text-xs font-semibold tracking-widest text-[var(--dilg-gold)] uppercase"
                    >
                        DILG Bohol Provincial Office
                    </p>
                    <h1
                        class="max-w-lg text-4xl leading-[1.04] font-semibold tracking-tight sm:text-4xl"
                    >
                        Daily Time Record
                    </h1>
                    <p
                        class="mt-5 max-w-sm text-base text-stone-100 dark:text-blue-100"
                    >
                        Track your workday, file Official Business, and review
                        attendance records.
                    </p>
                    <Button
                        as-child
                        class="mt-7 h-11 bg-white px-5 text-[#102b53] hover:bg-[#e7effb]"
                    >
                        <Link
                            :href="page.props.auth.user ? dashboard() : login()"
                        >
                            {{
                                page.props.auth.user
                                    ? 'Open dashboard'
                                    : 'Sign in to DTR'
                            }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Link>
                    </Button>
                </div>

                <div
                    class="relative flex items-center px-6 pb-8 sm:px-11 sm:pb-10 lg:py-14 lg:pr-12 lg:pl-0"
                >
                    <dl
                        class="w-full divide-y divide-white/15 border-t border-white/25 lg:border-t-0 lg:border-l lg:pl-8"
                    >
                        <div class="grid grid-cols-[2.5rem_1fr] gap-x-3 py-4">
                            <ScanLine
                                class="row-span-2 mt-1 size-5 text-[var(--dilg-gold)]"
                                aria-hidden="true"
                            />
                            <dt class="font-semibold">Time in and out</dt>
                            <dd
                                class="mt-0.5 text-sm text-stone-100 dark:text-blue-100"
                            >
                                Use your workplace QR or an access code.
                            </dd>
                        </div>
                        <div class="grid grid-cols-[2.5rem_1fr] gap-x-3 py-4">
                            <Briefcase
                                class="row-span-2 mt-1 size-5 text-[var(--dilg-gold)]"
                                aria-hidden="true"
                            />
                            <dt class="font-semibold">Official Business</dt>
                            <dd
                                class="mt-0.5 text-sm text-stone-100 dark:text-blue-100"
                            >
                                File a morning, afternoon, or whole-day entry.
                            </dd>
                        </div>
                        <div class="grid grid-cols-[2.5rem_1fr] gap-x-3 py-4">
                            <ClipboardCheck
                                class="row-span-2 mt-1 size-5 text-[var(--dilg-gold)]"
                                aria-hidden="true"
                            />
                            <dt class="font-semibold">
                                Attendance corrections
                            </dt>
                            <dd
                                class="mt-0.5 text-sm text-stone-100 dark:text-blue-100"
                            >
                                Request a correction and track its review.
                            </dd>
                        </div>
                    </dl>
                </div>
            </section>
        </main>
    </div>
</template>
