<script setup>
import {onMounted, ref, watch} from "vue";
import {useTimetableStore} from "../stores/timetableStore.js";
import EmissionFactors from "./EmissionFactors.vue";

const store = useTimetableStore();
const STORAGE_KEY = 'emissions.factors';

const distance = ref('');
const passengers = ref(40);
// Names the journey the distance was taken from; empty for a typed distance
const source = ref('');
const results = ref(null);
const failed = ref(false);
const scenarios = ref([]);
// Factors this visitor has changed, kept in their browser
const overrides = ref(loadOverrides());
let timer = null;
let latest = 0;

function loadOverrides() {
    try {
        const stored = JSON.parse(localStorage.getItem(STORAGE_KEY));
        return stored && typeof stored === 'object' ? stored : {};
    } catch {
        return {};
    }
}

watch(overrides, (value) => {
    try {
        if (Object.keys(value).length) localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
        else localStorage.removeItem(STORAGE_KEY);
    } catch (error) {
        console.warn(error); // storage can be unavailable; the values still apply until reload
    }
});

onMounted(async () => {
    try {
        const response = await fetch('/api/emissions/factors', {headers: {Accept: 'application/json'}});
        if (!response.ok) throw new Error(response.status);
        scenarios.value = (await response.json()).scenarios;
    } catch (error) {
        console.error(error);
    }
});

// Follow the selected journey, and drop its distance when the selection goes away
watch(() => store.segmentDistance, (kilometres) => {
    if (kilometres > 0) {
        distance.value = kilometres;
        source.value = `${store.trip.stops[store.fromIndex].name} - ${store.trip.stops[store.toIndex].name}`;
    } else if (source.value) {
        distance.value = '';
        source.value = '';
    }
}, {immediate: true});

watch([distance, passengers, overrides], () => {
    clearTimeout(timer);
    const request = ++latest;
    failed.value = false;

    if (!(distance.value > 0) || !(passengers.value >= 1)) {
        results.value = null;
        return;
    }

    timer = setTimeout(async () => {
        const params = new URLSearchParams({distance: distance.value, passengers: passengers.value});
        for (const [id, fields] of Object.entries(overrides.value)) {
            for (const [field, value] of Object.entries(fields)) params.set(`factors[${id}][${field}]`, value);
        }
        try {
            const response = await fetch(`/api/emissions?${params}`, {headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            if (request === latest) results.value = data.results;
        } catch (error) {
            console.error(error);
            if (request === latest) {
                results.value = null;
                failed.value = true;
            }
        }
    }, 250);
}, {immediate: true});

const number = (value, digits) => value === null ? '—' : value.toLocaleString('lv-LV', {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
});
const change = (value) => value === null || Math.abs(value) < 0.05
    ? '—'
    : `${value > 0 ? '+' : '−'}${number(Math.abs(value), 1)} %`;

const inputClass = 'mt-1 w-32 rounded-md border px-3 py-2 text-sm border-gray-300 bg-white text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white';
const headClass = 'px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300';
const cellClass = 'px-4 py-3 whitespace-nowrap text-sm tabular-nums';
</script>

<template>
    <section class="flex flex-col gap-3 text-gray-900 dark:text-gray-100">
        <h2 class="text-lg font-bold">SEG emisiju kalkulators</h2>

        <div class="flex flex-wrap items-end gap-4">
            <label class="text-sm font-medium">
                Attālums (km)
                <input type="number" min="0.1" max="5000" step="any" :class="[inputClass, 'block']"
                       v-model.number="distance" @input="source = ''"/>
            </label>
            <label class="text-sm font-medium">
                Pasažieru skaits autobusā
                <input type="number" min="1" max="200" step="1" :class="[inputClass, 'block']" v-model.number="passengers"/>
            </label>
            <p v-if="source" class="text-sm text-gray-500 pb-2">No izvēlētā brauciena: {{ source }}</p>
        </div>

        <EmissionFactors v-if="scenarios.length" :scenarios="scenarios" v-model:overrides="overrides"/>

        <p v-if="failed" class="text-sm text-red-600">
            Aprēķins neizdevās. Pārbaudiet attālumu, pasažieru skaitu un mainītos faktorus.
            <button v-if="Object.keys(overrides).length" type="button" class="underline" @click="overrides = {}">
                Atjaunot noklusējumus
            </button>
        </p>
        <p v-else-if="!results" class="text-sm text-gray-500">
            Izvēlieties braucienu starp divām pieturām vai ievadiet attālumu.
        </p>

        <div v-else class="overflow-x-auto border rounded-lg border-gray-200 dark:border-gray-700">
            <table data-testid="results" class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                <tr>
                    <th :class="headClass">Autobuss</th>
                    <th :class="headClass">Patēriņš</th>
                    <th :class="headClass">TTW, kg CO₂e</th>
                    <th :class="headClass">WTT, kg CO₂e</th>
                    <th :class="headClass">WTW, kg CO₂e</th>
                    <th :class="headClass">kg CO₂e uz km</th>
                    <th :class="headClass">kg CO₂e uz pasažieri</th>
                    <th :class="headClass">kg CO₂e uz pasažierkm</th>
                    <th :class="headClass">Pret dīzeli</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-900">
                <tr v-for="row in results" :key="row.id">
                    <td :class="[cellClass, 'font-medium']">{{ row.name }}</td>
                    <td v-if="row.energy === null" colspan="8" :class="[cellClass, 'text-gray-500']">
                        Ievadiet patēriņu sadaļā “Emisiju faktori un patēriņš”.
                    </td>
                    <template v-else>
                        <td :class="cellClass">{{ number(row.energy, 1) }} {{ row.unit }}</td>
                        <td :class="cellClass">{{ number(row.ttw_kg, 1) }}</td>
                        <td :class="cellClass">{{ number(row.wtt_kg, 1) }}</td>
                        <td :class="[cellClass, 'font-bold']">{{ number(row.wtw_kg, 1) }}</td>
                        <td :class="cellClass">{{ number(row.per_km_kg, 3) }}</td>
                        <td :class="cellClass">{{ number(row.per_passenger_kg, 2) }}</td>
                        <td :class="cellClass">{{ number(row.per_passenger_km_kg, 3) }}</td>
                        <td :class="cellClass">{{ change(row.change_percent) }}</td>
                    </template>
                </tr>
                </tbody>
            </table>
        </div>

        <p class="text-xs text-gray-500">
            TTW: izplūdes gāzes, WTT: degvielas vai elektrības ražošana un piegāde, WTW: kopā.
            Metodika: Rucins u.c. (2026), balstīta uz ISO 14083 un EN 16258.
        </p>
    </section>
</template>
