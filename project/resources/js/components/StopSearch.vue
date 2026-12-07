<script setup>
import {ref, watch} from "vue";

const props = defineProps({
    label: {type: String, required: true},
    modelValue: {type: Object, default: null},
    // Restricts results to stops reachable from this stop
    fromId: {type: Number, default: null},
    placeholder: {type: String, default: 'Meklēt pieturu...'},
});
const emit = defineEmits(['update:modelValue']);

const text = ref('');
const items = ref([]);
const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const active = ref(0);
let timer = null;
let latest = 0;

const reset = () => {
    clearTimeout(timer);
    latest++;
    items.value = [];
    loading.value = false;
    failed.value = false;
    active.value = 0;
};

watch(() => props.modelValue, (stop) => {
    text.value = stop?.name ?? '';
    reset();
}, {immediate: true});
watch(() => props.fromId, reset);

const onInput = (event) => {
    text.value = event.target.value;
    open.value = true;
    reset();

    if (text.value === '' && props.modelValue) {
        emit('update:modelValue', null);
    }
    if (text.value.trim().length < 2) return;

    const request = latest;
    loading.value = true;
    timer = setTimeout(async () => {
        const params = new URLSearchParams({query: text.value.trim()});
        if (props.fromId) params.set('from', props.fromId);
        try {
            const response = await fetch(`/api/stops/query?${params}`, {headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            if (request === latest) items.value = data;
        } catch (error) {
            console.error(error);
            if (request === latest) failed.value = true;
        } finally {
            if (request === latest) loading.value = false;
        }
    }, 250);
};

const select = (stop) => {
    text.value = stop.name;
    open.value = false;
    emit('update:modelValue', stop);
};

const move = (step) => {
    if (items.value.length) {
        active.value = (active.value + step + items.value.length) % items.value.length;
    }
};

// Leaving without choosing restores the current stop's name
const close = () => {
    open.value = false;
    text.value = props.modelValue?.name ?? '';
};
</script>

<template>
    <div class="relative w-full">
        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">
            {{ label }}
            <input
                type="text"
                :value="text"
                :placeholder="placeholder"
                autocomplete="off"
                @input="onInput"
                @focus="$event.target.select(); open = true"
                @blur="close"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="open && items[active] && select(items[active])"
                @keydown.esc="$event.target.blur()"
                class="mt-1 w-full rounded-md border py-2 px-3 shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 border-gray-300 bg-white text-gray-900 placeholder-gray-400 dark:border-gray-600 dark:bg-gray-800 dark:text-white"
            />
        </label>

        <ul
            v-if="open && text.trim().length >= 2 && text !== modelValue?.name"
            class="absolute z-20 mt-1 max-h-80 w-full overflow-auto rounded-md py-1 text-sm shadow-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700"
        >
            <li v-if="loading" class="py-2 px-3 italic text-gray-500">Meklē...</li>
            <li v-else-if="failed" class="py-2 px-3 text-red-600">Meklēšana neizdevās</li>
            <li v-else-if="!items.length" class="py-2 px-3 text-gray-500">Nekas netika atrasts</li>
            <li
                v-for="(stop, index) in items"
                :key="stop.id"
                @mousedown.prevent="select(stop); $event.target.closest('div').querySelector('input').blur()"
                @mouseenter="active = index"
                class="cursor-pointer select-none py-2 px-3 text-gray-900 dark:text-gray-100"
                :class="{'bg-blue-100 dark:bg-blue-900/40': index === active}"
            >
                <span class="block truncate font-medium">{{ stop.name }}</span>
                <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ stop.hint }}</span>
            </li>
        </ul>
    </div>
</template>
