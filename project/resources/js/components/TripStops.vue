<script setup>
import {computed} from "vue";
import {useTimetableStore} from "../stores/timetableStore.js";
import BaseTable from "./BaseTable.vue";

const store = useTimetableStore();

const columns = computed(() => [
    {key: 'name', label: 'Pietura'},
    {key: 'arrival', label: 'Pienāk'},
    {key: 'departure', label: 'Attiet'},
    ...(store.distances ? [{key: 'distance', label: 'Distance (km)'}, {key: 'address', label: 'Adrese'}] : []),
]);

const rows = computed(() => (store.trip?.stops ?? []).map((stop, index) => ({
    ...stop,
    distance: store.distances ? Math.round(store.distances[index] * 100) / 100 : null,
    address: index === 0 ? store.legs[0]?.start_address : store.legs[index - 1]?.end_address,
    highlighted: store.toIndex >= 0
        ? index >= store.fromIndex && index <= store.toIndex
        : index === store.fromIndex,
})));

// Selecting a stop of a trip shows that stop's own routes and departures
const showStop = (row) => {
    store.to = null;
    store.setFrom({id: row.group_id, name: row.name, lat: row.lat, lon: row.lon});
};
</script>

<template>
    <BaseTable v-if="store.trip" :columns="columns" :rows="rows" @row-click="showStop"/>
</template>
