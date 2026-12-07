<script setup>
import {computed} from "vue";
import {addDays, useTimetableStore} from "../stores/timetableStore.js";

const store = useTimetableStore();

const weekday = computed(() => store.date
    ? new Intl.DateTimeFormat('lv-LV', {weekday: 'long', timeZone: 'UTC'}).format(new Date(`${store.date}T12:00:00Z`))
    : '');

const quick = computed(() => store.meta ? [
    {label: 'Šodien', date: store.meta.today},
    {label: 'Rīt', date: addDays(store.meta.today, 1)},
] : []);

const buttonClass = 'rounded-md border px-3 py-2 text-sm border-gray-300 dark:border-gray-600 disabled:opacity-40 cursor-pointer';
const inputClass = 'rounded-md border px-3 py-2 text-sm border-gray-300 bg-white text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-white';
</script>

<template>
    <div v-if="store.meta" class="flex flex-wrap items-center gap-2 text-gray-900 dark:text-gray-100">
        <button type="button" :class="buttonClass" aria-label="Iepriekšējā diena"
                :disabled="store.date <= store.meta.min" @click="store.setDate(addDays(store.date, -1))">‹</button>
        <input type="date" :class="inputClass" aria-label="Datums" :value="store.date" :min="store.meta.min"
               :max="store.meta.max" @change="store.setDate($event.target.value)"/>
        <button type="button" :class="buttonClass" aria-label="Nākamā diena"
                :disabled="store.date >= store.meta.max" @click="store.setDate(addDays(store.date, 1))">›</button>
        <button v-for="option in quick" :key="option.label" type="button"
                :class="[buttonClass, {'bg-blue-600 text-white': store.date === option.date}]"
                @click="store.setDate(option.date)">{{ option.label }}</button>
        <span class="text-sm capitalize">{{ weekday }}</span>

        <label class="ml-auto flex items-center gap-2 text-sm">
            No plkst.
            <input type="time" :class="inputClass" v-model="store.time"/>
        </label>
        <button type="button" :class="buttonClass" :disabled="!store.time" @click="store.time = ''">Visa diena</button>
    </div>
</template>
