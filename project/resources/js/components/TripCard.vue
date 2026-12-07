<script setup>
import {computed} from "vue";
import {useTimetableStore} from "../stores/timetableStore.js";

const store = useTimetableStore();
const first = computed(() => store.trip?.stops[0]);
const last = computed(() => store.trip?.stops.at(-1));

const distance = computed(() => {
    if (!store.distances || store.fromIndex < 0 || store.toIndex < 0) return null;
    return Math.round((store.distances[store.toIndex] - store.distances[store.fromIndex]) * 100) / 100;
});
</script>

<template>
    <div v-if="store.trip" class="w-full rounded-xl shadow-lg overflow-hidden bg-blue-600 p-4 text-white flex flex-col gap-2">
        <div class="flex justify-between items-start gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider opacity-80 mb-1">Kods {{ store.trip.route_code }}</div>
                <h2 class="text-xl font-bold leading-tight">{{ store.trip.route_name }}</h2>
            </div>
            <div class="text-right">
                <div class="text-lg font-bold">{{ first?.departure }} - {{ last?.arrival }}</div>
                <div class="text-xs opacity-80">Attiet - Pienāk</div>
            </div>
        </div>
        <div v-if="store.toIndex >= 0" class="text-sm border-t border-white/30 pt-2">
            {{ store.trip.stops[store.fromIndex]?.name }} - {{ store.trip.stops[store.toIndex]?.name }}
            <template v-if="distance !== null"> = {{ distance }} km</template>
            <template v-else-if="store.distanceError"> (attālums nav pieejams)</template>
        </div>
    </div>
</template>
