<template>
    <div ref="mapRef" style="width: 100%; height: 500px; border-radius: 8px;"></div>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue';
import { storeToRefs } from 'pinia';
import {useDirectionStore} from "../stores/directionStore.js";
import {useTripStore} from "../stores/tripStore.js";

const mapRef = ref(null);
let map = null;
let markers = [];
let lines = [];

const directionStore = useDirectionStore();
const { legs, points } = storeToRefs(directionStore);

const tripStore = useTripStore();
const { fromStopIndex, toStopIndex } = storeToRefs(tripStore);

const initMap = () => {
    map = new google.maps.Map(mapRef.value, {
        center: { lat: 56.8796, lng: 24.6032 },
        zoom: 7,
    });
};

const clearLines = () => {
    lines.forEach(l => l.setMap(null));
    lines = [];
}

const clearMarkers = () => {
    markers.forEach(m => m.setMap(null));
    markers = [];
};

const addLine = (path, strokeColor = "#4285F4") => {
    const line = new google.maps.Polyline({
        path: path,
        strokeColor: strokeColor,
        strokeWeight: 5,
    });

    line.setMap(map);

    lines.push(line);

    const bounds = new google.maps.LatLngBounds();
    path.forEach(coords => bounds.extend(coords));
    map.fitBounds(bounds);
}

const addMarker = (coordinates, iconOptions = {}) => {
    const marker = new google.maps.Marker({
        position: coordinates,
        map: map,
        icon: {
            path: google.maps.SymbolPath.CIRCLE,
            scale: 5,
            fillColor: "#FFFFFF",
            fillOpacity: 1,
            strokeWeight: 2,
            strokeColor: "#4285F4",
            ...iconOptions
        },
    });

    markers.push(marker);
}

watch([legs, points, fromStopIndex, toStopIndex], ([newLegs, newCoordinates, newFromStopIndex, newToStopIndex]) => {
    if (!map) {
        return;
    }

    clearLines();
    for (let i = 0; i < newLegs.length; i++) {
        let color = i >= newToStopIndex && i <= newFromStopIndex ? "#de1212" : "#4285F4";
        const leg = newLegs[i];
        let polylines = [];
        for (const step of (leg?.steps ?? [])) {
            polylines = [...polylines, ...google.maps.geometry.encoding.decodePath(step?.polyline?.points ?? '')];
        }

        addLine(polylines, color);
    }

    clearMarkers();
    for (const coordinates of newCoordinates) {
        addMarker(coordinates);
    }
}, { deep: true });


onMounted(() => {
    if (window.google) {
        initMap();
    }
});
</script>
