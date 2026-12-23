<script setup lang="ts">
import type * as Leaflet from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { GeofenceStatus } from '@/types/dtr';

export type MapWorkplace = {
    id: number;
    name: string;
    latitude: number;
    longitude: number;
    geofence_radius_meters: number;
};

export type MapPoint = {
    id: number;
    latitude: number;
    longitude: number;
    status: GeofenceStatus;
    simulated?: boolean;
    label: string;
};

const props = withDefaults(
    defineProps<{
        workplaces: MapWorkplace[];
        points?: MapPoint[];
        heightClass?: string;
        pickable?: boolean;
    }>(),
    { points: () => [], heightClass: 'h-[480px]', pickable: false },
);

const emit = defineEmits<{
    select: [id: number];
    pick: [latitude: number, longitude: number];
}>();

const container = ref<HTMLDivElement | null>(null);
const loading = ref(true);
const failed = ref(false);
let L: typeof Leaflet;
let map: Leaflet.Map | null = null;
let layer: Leaflet.LayerGroup | null = null;

const statusColors: Record<GeofenceStatus, string> = {
    within: '#10b981',
    outside: '#ef4444',
    unverified: '#f59e0b',
};

function escapeHtml(value: string): string {
    return value.replace(/[&<>"']/g, (char) => `&#${char.charCodeAt(0)};`);
}

function render(): void {
    if (!map || !layer) {
        return;
    }

    layer.clearLayers();
    const bounds: Leaflet.LatLngExpression[] = [];

    props.workplaces.forEach((workplace) => {
        const center: Leaflet.LatLngExpression = [
            workplace.latitude,
            workplace.longitude,
        ];
        const boundary = L.circle(center, {
            radius: workplace.geofence_radius_meters,
            color: '#2563eb',
            weight: 2,
            fillColor: '#3b82f6',
            fillOpacity: 0.08,
        }).addTo(layer!);

        if (props.points.length === 0) {
            const area = boundary.getBounds();
            bounds.push(area.getSouthWest(), area.getNorthEast());
        } else {
            bounds.push(center);
        }

        L.circleMarker(center, {
            radius: 6,
            color: '#1d4ed8',
            fillColor: '#1d4ed8',
            fillOpacity: 1,
        })
            .bindTooltip(
                `<strong>${escapeHtml(workplace.name)}</strong><br>Radius ${workplace.geofence_radius_meters} m`,
            )
            .addTo(layer!);
    });

    props.points.forEach((point) => {
        const position: Leaflet.LatLngExpression = [
            point.latitude,
            point.longitude,
        ];
        bounds.push(position);

        L.circleMarker(position, {
            radius: 7,
            color: point.simulated ? '#7c3aed' : '#ffffff',
            weight: point.simulated ? 3 : 2,
            dashArray: point.simulated ? '3 3' : undefined,
            fillColor: statusColors[point.status],
            fillOpacity: 0.95,
        })
            .bindTooltip(
                escapeHtml(point.label) +
                    (point.simulated ? '<br><em>SIMULATED</em>' : ''),
            )
            .on('click', () => emit('select', point.id))
            .addTo(layer!);
    });

    if (bounds.length === 1) {
        map.setView(bounds[0], 17);
    } else if (bounds.length > 1) {
        map.fitBounds(L.latLngBounds(bounds), {
            padding: [32, 32],
            maxZoom: 18,
        });
    }
}

onMounted(async () => {
    try {
        L = (await import('leaflet')).default;
    } catch {
        failed.value = true;
        return;
    } finally {
        loading.value = false;
    }

    if (!container.value) {
        return;
    }

    map = L.map(container.value, { scrollWheelZoom: true }).setView(
        [14.5995, 120.9842],
        13,
    );
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution:
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    layer = L.layerGroup().addTo(map);

    if (props.pickable) {
        map.on('click', (event: Leaflet.LeafletMouseEvent) =>
            emit(
                'pick',
                Number(event.latlng.lat.toFixed(7)),
                Number(event.latlng.lng.toFixed(7)),
            ),
        );
    }

    render();
});

watch(() => [props.workplaces, props.points], render, { deep: true });

onBeforeUnmount(() => {
    map?.remove();
    map = null;
});
</script>

<template>
    <div
        class="relative isolate z-0 w-full overflow-hidden rounded-xl border bg-muted"
        :class="heightClass"
    >
        <div ref="container" class="size-full" />
        <p
            v-if="loading || failed"
            role="status"
            class="absolute inset-0 grid place-items-center p-4 text-center text-sm text-muted-foreground"
            :class="{ 'motion-safe:animate-pulse': loading }"
        >
            {{
                failed
                    ? 'Map unavailable. Refresh the page to try again.'
                    : 'Loading map…'
            }}
        </p>
    </div>
</template>
