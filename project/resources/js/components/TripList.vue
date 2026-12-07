<script setup>
import {computed} from "vue";
import {useTimetableStore} from "../stores/timetableStore.js";

const store = useTimetableStore();

const afterTime = (rows) => store.time ? rows.filter(row => row.departure >= store.time) : rows;

const rows = computed(() => {
    if (store.journeys) return afterTime(store.journeys);
    const departures = store.board?.departures ?? [];
    return afterTime(store.routeFilter ? departures.filter(row => row.route_id === store.routeFilter) : departures);
});

const open = (row) => store.openTrip(row.trip_id, store.journeys
    ? {from: row.from_sequence, to: row.to_sequence}
    : {from: row.stop_sequence, to: null});

const chipClass = (selected) => [
    'rounded-full border px-3 py-1 text-xs cursor-pointer',
    selected ? 'bg-blue-600 text-white border-blue-600' : 'border-gray-300 dark:border-gray-600',
];
</script>

<template>
    <div class="flex flex-col gap-3 text-gray-900 dark:text-gray-100">
        <p v-if="store.error" class="text-sm text-red-600">{{ store.error }}</p>
        <p v-if="store.loading" class="text-sm text-gray-500">Ielādē...</p>
        <p v-else-if="!store.from" class="text-sm text-gray-500">
            Izvēlieties pieturu, lai redzētu tās maršrutus un reisus. Pievienojiet galapunktu, lai meklētu braucienu.
        </p>

        <div v-if="store.board" class="flex flex-col gap-2">
            <h2 class="text-lg font-bold">{{ store.board.stop.name }}: maršruti</h2>
            <div class="flex flex-wrap gap-2 max-h-32 overflow-auto">
                <button type="button" :class="chipClass(!store.routeFilter)" @click="store.routeFilter = null">Visi</button>
                <button v-for="route in store.board.routes" :key="route.id" type="button"
                        :class="chipClass(store.routeFilter === route.id)" @click="store.routeFilter = route.id">
                    {{ route.code }} {{ route.name }}
                </button>
            </div>
        </div>

        <template v-if="store.board || store.journeys">
            <p v-if="!rows.length" class="text-sm text-gray-500">
                Izvēlētajā datumā {{ store.time ? `pēc plkst. ${store.time} ` : '' }}reisu nav.
            </p>
            <ul v-else class="max-h-96 overflow-auto divide-y divide-gray-200 dark:divide-gray-700 border rounded-lg border-gray-200 dark:border-gray-700">
                <li v-for="row in rows" :key="`${row.trip_id}-${row.service_date}-${row.stop_sequence ?? row.from_sequence}`">
                    <button type="button" @click="open(row)"
                            class="flex w-full items-center gap-4 px-4 py-2 text-left text-sm cursor-pointer hover:bg-blue-50 dark:hover:bg-blue-900/30"
                            :class="{'bg-blue-100 dark:bg-blue-900/50': store.trip?.id === row.trip_id}">
                        <span class="font-bold tabular-nums">
                            {{ row.departure }}<template v-if="row.arrival"> – {{ row.arrival }}</template>
                        </span>
                        <span class="text-xs rounded bg-gray-100 dark:bg-gray-800 px-2 py-0.5">{{ row.route_code }}</span>
                        <span class="truncate">
                            {{ row.route_name }}<template v-if="row.destination"> → {{ row.destination }}</template>
                        </span>
                    </button>
                </li>
            </ul>
        </template>
    </div>
</template>
