<script setup>
import {onMounted} from "vue";
import StopSearch from "./components/StopSearch.vue";
import DatePicker from "./components/DatePicker.vue";
import TripList from "./components/TripList.vue";
import TripCard from "./components/TripCard.vue";
import TripStops from "./components/TripStops.vue";
import MapRoute from "./components/MapRoute.vue";
import GhgCalculator from "./components/GhgCalculator.vue";
import {useTimetableStore} from "./stores/timetableStore.js";

const store = useTimetableStore();
onMounted(() => store.init());
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-col sm:flex-row sm:items-end gap-2">
            <StopSearch label="Pietura no" :model-value="store.from" @update:model-value="store.setFrom"/>
            <button type="button" aria-label="Mainīt virzienu" title="Mainīt virzienu" @click="store.swap()"
                    class="rounded-md border border-gray-300 dark:border-gray-600 dark:text-white px-3 py-2 cursor-pointer">⇄</button>
            <StopSearch label="Pietura līdz" :model-value="store.to" :from-id="store.from?.id ?? null"
                        @update:model-value="store.setTo" placeholder="Nav obligāti"/>
        </div>
        <DatePicker/>
        <TripList/>
        <TripCard/>
        <GhgCalculator/>
        <MapRoute/>
        <TripStops/>
    </div>
</template>
