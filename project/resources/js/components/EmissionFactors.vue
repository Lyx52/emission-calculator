<script setup>
import {computed} from "vue";

const props = defineProps({
    // Default scenarios from the server
    scenarios: {type: Array, required: true},
    // The visitor's changed values only: {scenarioId: {field: value}}
    overrides: {type: Object, required: true},
});
const emit = defineEmits(['update:overrides']);

const columns = [
    {field: 'per_km', title: 'Patēriņš'},
    {field: 'ttw_fossil', title: 'EF TTW,fos'},
    {field: 'wtt_fossil', title: 'EF WTT,fos'},
    {field: 'biogenic_fraction', title: 'B_f'},
    {field: 'wtt_biogenic', title: 'EF WTT,biog'},
];

// Fuel consumption is entered per 100 km, electricity per km
const per100 = (scenario) => scenario.unit !== 'kWh';
const scale = (scenario, field) => field === 'per_km' && per100(scenario) ? 100 : 1;
const unitOf = (scenario) => `${scenario.unit}/${per100(scenario) ? '100 km' : 'km'}`;

const value = (scenario, field) => props.overrides[scenario.id]?.[field] ?? scenario[field];
const changed = (scenario, field) => props.overrides[scenario.id]?.[field] !== undefined;
const edited = computed(() => Object.keys(props.overrides).length > 0);

const format = (number, digits = 6, minimum = 0) => number.toLocaleString('lv-LV', {
    minimumFractionDigits: minimum,
    maximumFractionDigits: digits,
    useGrouping: false,
});
const shown = (scenario, field) => {
    const current = value(scenario, field);
    return current === null ? '' : format(current * scale(scenario, field));
};

// Limits matching the server's validation
const accepts = (field, number) => {
    if (!Number.isFinite(number) || number < 0) return false;
    if (field === 'per_km') return number > 0 && number <= 100;
    return number <= (field === 'biogenic_fraction' ? 1 : 100);
};

// An empty field goes back to the default; anything unusable is discarded
const change = (scenario, field, event) => {
    const text = event.target.value.trim().replace(',', '.');
    // Rounding removes the noise of dividing by 100, so a retyped default is recognised
    const number = Number((Number(text) / scale(scenario, field)).toPrecision(12));

    if (text === '' || accepts(field, number)) {
        const next = {...props.overrides, [scenario.id]: {...props.overrides[scenario.id]}};
        if (text === '' || number === scenario[field]) delete next[scenario.id][field];
        else next[scenario.id][field] = number;
        if (!Object.keys(next[scenario.id]).length) delete next[scenario.id];

        emit('update:overrides', next);
        const current = next[scenario.id]?.[field] ?? scenario[field];
        event.target.value = current === null ? '' : format(current * scale(scenario, field));
    } else {
        event.target.value = shown(scenario, field);
    }
};

// Formula (2): kg CO2e per litre or kWh
const wtw = (scenario) => {
    const biogenic = value(scenario, 'biogenic_fraction');
    return (1 - biogenic) * (value(scenario, 'ttw_fossil') + value(scenario, 'wtt_fossil'))
        + biogenic * value(scenario, 'wtt_biogenic');
};

const headClass = 'px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-300';
const cellClass = 'px-3 py-2 whitespace-nowrap text-sm tabular-nums';
const inputClass = 'w-20 rounded-md border px-2 py-1 text-sm bg-white text-gray-900 dark:bg-gray-800 dark:text-white';
const plainBorder = 'border-gray-300 dark:border-gray-600';
const changedBorder = 'border-amber-500 ring-1 ring-amber-500';
</script>

<template>
    <details class="rounded-lg border border-gray-200 dark:border-gray-700">
        <summary class="cursor-pointer px-4 py-3 text-sm font-medium">
            Emisiju faktori un patēriņš
            <span v-if="edited" class="ml-2 text-amber-600">(mainīti)</span>
        </summary>

        <div class="flex flex-col gap-3 border-t border-gray-200 p-3 dark:border-gray-700">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead>
                    <tr>
                        <th :class="headClass">Autobuss</th>
                        <th v-for="column in columns" :key="column.field" :class="headClass">{{ column.title }}</th>
                        <th :class="headClass">EF WTW</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    <tr v-for="scenario in scenarios" :key="scenario.id" :data-scenario="scenario.id">
                        <td :class="cellClass">
                            <span class="font-medium">{{ scenario.name }}</span>
                            <span class="block text-xs text-gray-500">{{ scenario.label }}, kg CO₂e/{{ scenario.unit }}</span>
                        </td>
                        <td v-for="column in columns" :key="column.field" :class="cellClass">
                            <input type="text" inputmode="decimal" :data-field="column.field"
                                   :aria-label="`${scenario.name}: ${column.title}`"
                                   :class="[inputClass, changed(scenario, column.field) ? changedBorder : plainBorder]"
                                   :value="shown(scenario, column.field)"
                                   :placeholder="scenario[column.field] === null ? 'ievadiet' : ''"
                                   @change="change(scenario, column.field, $event)"/>
                            <span v-if="column.field === 'per_km'" class="ml-1 text-xs text-gray-500">{{ unitOf(scenario) }}</span>
                        </td>
                        <td :class="[cellClass, 'font-bold']">{{ format(wtw(scenario), 3, 3) }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" :disabled="!edited" @click="emit('update:overrides', {})"
                        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm disabled:opacity-50 dark:border-gray-600">
                    Atjaunot noklusējumus
                </button>
                <p class="text-xs text-gray-500">Izmaiņas saglabājas tikai šajā pārlūkā.</p>
            </div>

            <p class="text-xs text-gray-500">
                Emisiju faktori: dīzelis un B7 – ERDev vērtības; benzīns, LPG, HVO100 un dabasgāze –
                pārrēķināti no JEC v5; elektrība – 2025. gada vidējā Latvijā saražotās elektroenerģijas
                intensitāte. Biogēnās daļas sadegšanas CO₂ neieskaita.
            </p>
            <p class="text-xs text-gray-500">
                Patēriņš: dīzelim un elektroautobusam – no raksta. Benzīnam, LPG un dabasgāzei tas ir
                aptuvens novērtējums no dīzeļa 28 l/100 km: benzīnam un LPG pēc viena autobusa modeļa
                (LiAZ-677) patēriņa normām (AM-23-r), dabasgāzei pieņemot par 40 % lielāku enerģijas
                patēriņu (Lielbritānijas zemu emisiju autobusu programmas mērījumi).
            </p>
        </div>
    </details>
</template>
