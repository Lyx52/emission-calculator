<template>
    <div>
        <div ref="mapRef" style="width: 100%; height: 500px; border-radius: 8px;"></div>
        <p v-if="unavailable" class="text-sm text-gray-500">Karte nav pieejama.</p>
    </div>
</template>

<script setup>
import {ref, onMounted, onUnmounted, watch} from 'vue';
import {useTimetableStore} from "../stores/timetableStore.js";

const store = useTimetableStore();
const mapRef = ref(null);
const unavailable = ref(false);
let map = null;
let overlays = [];
let timer = null;

const clear = () => {
    overlays.forEach(overlay => overlay.setMap(null));
    overlays = [];
};

const addLine = (path, strokeColor, zIndex) => {
    overlays.push(new google.maps.Polyline({path, strokeColor, strokeWeight: 5, zIndex, map}));
};

const addMarker = (stop, highlighted) => {
    const marker = new google.maps.Marker({
        position: {lat: stop.lat, lng: stop.lon},
        title: stop.name,
        map,
        icon: {
            path: google.maps.SymbolPath.CIRCLE,
            scale: highlighted ? 7 : 5,
            fillColor: "#FFFFFF",
            fillOpacity: 1,
            strokeWeight: 2,
            strokeColor: highlighted ? "#de1212" : "#4285F4",
        },
    });
    if (stop.group_id) {
        marker.addListener('click', () => {
            store.to = null;
            store.setFrom({id: stop.group_id, name: stop.name, lat: stop.lat, lon: stop.lon});
        });
    }
    overlays.push(marker);
};

// Index of the path point closest to a stop, searching from `start`
const nearest = (path, stop, start = 0) => {
    let best = start;
    let bestDistance = Infinity;
    for (let i = start; i < path.length; i++) {
        const distance = (path[i].lat() - stop.lat) ** 2 + ((path[i].lng() - stop.lon) * 0.55) ** 2;
        if (distance < bestDistance) {
            best = i;
            bestDistance = distance;
        }
    }
    return best;
};

const draw = () => {
    if (!map) return;
    clear();

    const trip = store.trip;
    if (!trip) {
        const stop = store.board?.stop ?? store.from;
        if (stop?.lat) {
            addMarker(stop, true);
            map.setCenter({lat: stop.lat, lng: stop.lon});
            map.setZoom(14);
        }
        return;
    }

    const path = trip.polyline
        ? google.maps.geometry.encoding.decodePath(trip.polyline)
        : trip.stops.map(stop => new google.maps.LatLng(stop.lat, stop.lon));
    addLine(path, "#4285F4", 1);

    const from = store.fromIndex;
    const to = store.toIndex;
    if (from >= 0 && to >= 0) {
        const start = nearest(path, trip.stops[from]);
        addLine(path.slice(start, nearest(path, trip.stops[to], start) + 1), "#de1212", 2);
    }

    const bounds = new google.maps.LatLngBounds();
    trip.stops.forEach((stop, index) => {
        addMarker(stop, index === from || index === to);
        bounds.extend({lat: stop.lat, lng: stop.lon});
    });
    map.fitBounds(bounds);
};

watch(() => [store.trip, store.segment, store.board, store.from], draw);

// The Maps script loads asynchronously, so wait for it before creating the map
onMounted(() => {
    let attempts = 0;
    const init = () => {
        if (window.google?.maps?.Map && window.google.maps.geometry) {
            map = new google.maps.Map(mapRef.value, {center: {lat: 56.8796, lng: 24.6032}, zoom: 7});
            draw();
        } else if (++attempts < 50) {
            timer = setTimeout(init, 200);
        } else {
            unavailable.value = true;
        }
    };
    init();
});

onUnmounted(() => clearTimeout(timer));
</script>
