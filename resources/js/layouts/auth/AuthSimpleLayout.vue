<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';

defineProps<{ title?: string; description?: string }>();

const now = ref(new Date());
const timeZone = 'Asia/Manila';
const clock = new Intl.DateTimeFormat('en-US', {
    timeZone,
    hour: 'numeric',
    minute: '2-digit',
    timeZoneName: 'short',
});
const calendar = new Intl.DateTimeFormat('en-US', {
    timeZone,
    dateStyle: 'full',
});
const date = computed(() => calendar.format(now.value));
let timer: number;
onMounted(() => {
    timer = window.setInterval(() => {
        now.value = new Date();
    }, 1000);
});
onUnmounted(() => window.clearInterval(timer));

const ribbons = [
    Array.from(
        { length: 16 },
        (_, i) =>
            `M-100 ${130 + i * 15} C290 ${50 + i * 21} 310 ${620 - i * 13} 760 313 S1180 ${70 + i * 19} 1630 ${430 - i * 15}`,
    ),
    Array.from(
        { length: 16 },
        (_, i) =>
            `M-100 ${450 - i * 14} C350 ${570 - i * 13} 420 ${95 + i * 10} 780 310 S1200 ${400 - i * 13} 1620 ${170 + i * 14}`,
    ),
];
</script>

<template>
    <div class="flex min-h-svh flex-col bg-card text-foreground">
        <div class="brand-stripe" aria-hidden="true"></div>
        <header class="border-b">
            <div
                class="mx-auto flex min-h-[86px] w-[90%] max-w-7xl items-center justify-between gap-4 md:min-h-[100px]"
            >
                <div class="flex items-center gap-3.5">
                    <img
                        src="/dilg-seal.png"
                        alt="DILG seal"
                        class="size-[51px] shrink-0 md:size-[66px]"
                    />
                    <div>
                        <p
                            class="text-[17px] font-extrabold tracking-tight md:text-[21px]"
                        >
                            DILG Bohol Provincial Office
                        </p>
                        <p class="text-xs text-muted-foreground md:text-sm">
                            Department of the Interior and Local Government
                        </p>
                    </div>
                </div>
                <aside
                    aria-label="Philippine Standard Time"
                    class="hidden text-right md:block"
                >
                    <p class="text-lg font-extrabold tabular-nums">
                        {{ clock.format(now) }}
                    </p>
                    <p class="text-sm text-muted-foreground">{{ date }}</p>
                </aside>
            </div>
        </header>
        <main
            class="relative isolate grid flex-1 grid-cols-1 place-items-center overflow-hidden bg-background px-4 py-8 md:py-10"
        >
            <svg
                aria-hidden="true"
                class="wave"
                viewBox="0 0 1500 600"
                preserveAspectRatio="none"
                fill="none"
            >
                <defs>
                    <linearGradient id="ribbon">
                        <stop stop-color="#fcd116" />
                        <stop offset=".3" stop-color="#edaa03" />
                        <stop offset=".7" stop-color="#ce1126" />
                        <stop offset="1" stop-color="#ce1126" />
                    </linearGradient>
                </defs>
                <g
                    v-for="(lines, index) in ribbons"
                    :key="index"
                    stroke="url(#ribbon)"
                    :opacity="index ? 0.16 : 0.33"
                >
                    <path v-for="line in lines" :key="line" :d="line" />
                </g>
            </svg>
            <section
                class="auth-card w-full max-w-[450px] min-w-0 rounded-2xl border bg-card px-5 py-7 shadow-[0_18px_50px_-15px_#67462322] md:rounded-[20px] md:px-10 md:py-9"
            >
                <div class="mb-6 text-center">
                    <h1
                        class="text-[28px] leading-tight font-extrabold tracking-tight md:text-[33px]"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="mt-1.5 text-sm text-muted-foreground md:text-[15px]"
                    >
                        {{ description }}
                    </p>
                </div>
                <slot />
            </section>
        </main>
        <footer class="border-t">
            <div
                class="flex min-h-14 items-center justify-center px-4 text-center text-xs text-muted-foreground md:min-h-16 md:text-sm"
            >
                © {{ now.getFullYear() }} DILG Bohol Provincial Office
            </div>
        </footer>
    </div>
</template>

<style scoped>
.brand-stripe {
    flex: 0 0 5px;
    background: #fcd116;
}
.brand-stripe::before {
    content: '';
    display: block;
    height: 100%;
    background: #ce1126;
    transform-origin: left;
    transform: scaleX(0.72);
}
@media (prefers-reduced-motion: no-preference) {
    .brand-stripe::before {
        animation: stripe-shift 9s ease-in-out infinite alternate;
    }
}
@keyframes stripe-shift {
    to {
        transform: scaleX(0.37);
    }
}
main {
    background-image:
        radial-gradient(ellipse at -8% 82%, #fcd11626, transparent 47%),
        radial-gradient(ellipse at 110% 32%, #ce112614, transparent 45%);
}
.wave {
    width: 116%;
    height: 78%;
    position: absolute;
    inset: 12% -8% auto;
    z-index: -1;
    pointer-events: none;
}
.wave g {
    transform-origin: center;
    animation: drift 12s ease-in-out infinite alternate;
}
.wave g + g {
    animation-duration: 16s;
    animation-delay: -9s;
}
@keyframes drift {
    from {
        transform: translate(-4%, 3%) scaleY(0.88);
    }
    to {
        transform: translate(4%, -3%) scaleY(1.1);
    }
}
@media (max-width: 760px) {
    .wave {
        width: 165%;
        height: 98%;
        left: -32%;
        top: 2%;
    }
}
@media (min-width: 761px) and (max-height: 820px) {
    header > div {
        min-height: 80px;
    }
    header img {
        width: 54px;
        height: 54px;
    }
    main {
        padding-block: 18px;
    }
    .auth-card {
        padding-block: 26px;
    }
    footer > div {
        min-height: 52px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .wave g {
        animation: none;
    }
}
</style>
