<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { LocateFixed } from '@lucide/vue';
import { computed, ref } from 'vue';
import GeofenceMap from '@/components/dtr/GeofenceMap.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { getCurrentLocation } from '@/lib/dtr';
import { index, store, update } from '@/routes/admin/workplaces';
import type { Workplace } from '@/types/dtr';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Workplaces', href: index() }] },
});

const props = defineProps<{
    workplace:
        | (Workplace & {
              address: string | null;
              is_active: boolean;
          })
        | null;
    maxRadius: number;
    defaults: {
        geofence_radius_meters: number;
    } | null;
}>();

const form = useForm({
    name: props.workplace?.name ?? '',
    address: props.workplace?.address ?? '',
    latitude: props.workplace?.latitude ?? 14.5995124,
    longitude: props.workplace?.longitude ?? 120.9842195,
    geofence_radius_meters:
        props.workplace?.geofence_radius_meters ??
        props.defaults?.geofence_radius_meters ??
        100,
    is_active: props.workplace?.is_active ?? true,
});

const locating = ref(false);
const locateMessage = ref<string | null>(null);

const previewWorkplace = computed(() => [
    {
        id: props.workplace?.id ?? 0,
        name: form.name || 'New workplace',
        latitude: Number(form.latitude),
        longitude: Number(form.longitude),
        geofence_radius_meters: Number(form.geofence_radius_meters),
    },
]);

function pick(latitude: number, longitude: number): void {
    form.latitude = latitude;
    form.longitude = longitude;
}

async function useCurrentLocation(): Promise<void> {
    locating.value = true;
    const result = await getCurrentLocation();
    locating.value = false;

    if (result.ok) {
        pick(
            Number(result.latitude.toFixed(7)),
            Number(result.longitude.toFixed(7)),
        );
        locateMessage.value = `Location set (accuracy ±${Math.round(result.accuracy)} m).`;
    } else {
        locateMessage.value = result.error;
    }
}

function submit(): void {
    if (props.workplace) {
        form.put(update.url(props.workplace.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <Head :title="workplace ? `Edit ${workplace.name}` : 'New workplace'" />

    <div class="flex flex-col gap-4 p-4 md:p-6">
        <h1 class="text-xl font-semibold tracking-tight">
            {{ workplace ? `Edit ${workplace.name}` : 'New workplace' }}
        </h1>

        <div class="grid gap-6 lg:grid-cols-[380px_1fr]">
            <form
                class="space-y-4 rounded-xl border bg-card p-4"
                @submit.prevent="submit"
            >
                <div class="grid gap-1.5">
                    <Label for="name">Workplace name</Label>
                    <Input id="name" v-model="form.name" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="address"
                        >Address
                        <span class="text-muted-foreground"
                            >(optional)</span
                        ></Label
                    >
                    <Input id="address" v-model="form.address" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="grid gap-1.5">
                        <Label for="latitude">Latitude</Label>
                        <Input
                            id="latitude"
                            v-model.number="form.latitude"
                            type="number"
                            step="0.0000001"
                            required
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="longitude">Longitude</Label>
                        <Input
                            id="longitude"
                            v-model.number="form.longitude"
                            type="number"
                            step="0.0000001"
                            required
                        />
                    </div>
                </div>
                <InputError
                    :message="form.errors.latitude || form.errors.longitude"
                />
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="locating"
                        @click="useCurrentLocation"
                    >
                        <LocateFixed />
                        {{ locating ? 'Locating…' : 'Use my current location' }}
                    </Button>
                    <p
                        v-if="locateMessage"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ locateMessage }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Or click the map to place the workplace.
                    </p>
                </div>
                <div class="grid gap-1.5">
                    <Label for="geofence_radius_meters"
                        >Geofence radius (meters)</Label
                    >
                    <Input
                        id="geofence_radius_meters"
                        v-model.number="form.geofence_radius_meters"
                        type="number"
                        min="10"
                        :max="maxRadius"
                        required
                    />
                    <InputError :message="form.errors.geofence_radius_meters" />
                    <p class="text-xs text-muted-foreground">
                        The radius can be up to {{ maxRadius }} m. The GPS
                        accuracy limit is half the radius, capped at 50 m. Less
                        precise readings are recorded for review.
                    </p>
                </div>
                <label v-if="workplace" class="flex items-center gap-2 text-sm">
                    <Checkbox
                        :model-value="!form.is_active"
                        @update:model-value="form.is_active = $event !== true"
                    />
                    Archive workplace
                </label>
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="form.processing"
                >
                    {{ workplace ? 'Save changes' : 'Create workplace' }}
                </Button>
            </form>

            <div class="space-y-2">
                <GeofenceMap
                    :workplaces="previewWorkplace"
                    pickable
                    height-class="h-[520px]"
                    @pick="pick"
                />
                <p class="text-xs text-muted-foreground">
                    The blue circle shows the geofence radius.
                </p>
            </div>
        </div>
    </div>
</template>
