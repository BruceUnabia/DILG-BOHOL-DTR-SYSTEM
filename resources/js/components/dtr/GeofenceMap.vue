<script setup lang="ts">
import L from 'leaflet';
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
let map: L.Map | null = null;
let layer: L.LayerGroup | null = null;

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
    const bounds: L.LatLngExpression[] = [];

    props.workplaces.forEach((workplace) => {
        const center: L.LatLngExpression = [
            workplace.latitude,
            workplace.longitude,
        ];
        bounds.push(center);

        L.circle(center, {
            radius: workplace.geofence_radius_meters,
            color: '#2563eb',
            weight: 2,
            fillColor: '#3b82f6',
            fillOpacity: 0.08,
        }).addTo(layer!);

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
        const position: L.LatLngExpression = [point.latitude, point.longitude];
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

onMounted(() => {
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
        map.on('click', (event: L.LeafletMouseEvent) =>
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
        ref="container"
        class="isolate z-0 w-full rounded-xl border"
        :class="heightClass"
    />
</template>
