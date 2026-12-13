<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{ serverTime: string }>();
const current = ref(new Date(props.serverTime));
const clockFormat = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Manila',
    hour12: true,
    hour: 'numeric',
    minute: '2-digit',
});
const dateFormat = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Manila',
    weekday: 'long',
    day: 'numeric',
    month: 'short',
});
const parts = computed(() =>
    Object.fromEntries(
        clockFormat
            .formatToParts(current.value)
            .map((part) => [part.type, part.value]),
    ),
);
let offset = 0;
let timer: number | undefined;
function tick(): void {
    current.value = new Date(Date.now() + offset);
}
watch(
    () => props.serverTime,
    (value) => {
        offset = Date.parse(value) - Date.now();
        tick();
    },
    { immediate: true },
);
function resume(): void {
    window.clearInterval(timer);
    if (!document.hidden) {
        tick();
        timer = window.setInterval(tick, 1000);
    }
}
onMounted(() => {
    resume();
    document.addEventListener('visibilitychange', resume);
});
onUnmounted(() => {
    window.clearInterval(timer);
    document.removeEventListener('visibilitychange', resume);
});
</script>

<template>
    <div class="flex items-center gap-4">
        <div
            class="dial"
            :style="{ '--angle': current.getUTCSeconds() * 6 + 'deg' }"
        >
            <time
                class="text-[clamp(1.75rem,8vw,2.25rem)] leading-none font-semibold tracking-tight tabular-nums"
                :datetime="current.toISOString()"
                >{{ parts.hour }}:{{ parts.minute }}</time
            >
            <span class="mt-1 text-xs tracking-wide"
                >{{ parts.dayPeriod }} · PHT</span
            >
        </div>
        <div class="min-w-0">
            <p
                class="text-xs font-bold tracking-wide text-[var(--dilg-gold)] uppercase"
            >
                {{ dateFormat.format(current) }}
            </p>
            <slot />
        </div>
    </div>
</template>

<style scoped>
.dial {
    position: relative;
    display: grid;
    flex: 0 0 min(42%, 9rem);
    aspect-ratio: 1;
    place-content: center;
    text-align: center;
}
.dial::before,
.dial::after {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    content: '';
}
.dial::before {
    background: repeating-conic-gradient(#e3edff 0 1deg, transparent 1deg 6deg);
    mask: radial-gradient(closest-side, transparent 85%, black 87%);
}
.dial::after {
    background: radial-gradient(
        circle at 50% 4%,
        var(--dilg-gold) 0 3px,
        transparent 4px
    );
    transform: rotate(var(--angle));
}
@media (prefers-reduced-motion: reduce) {
    .dial::after {
        transform: none;
    }
}
</style>
