import {defineStore} from "pinia";

const getJson = async (url) => {
    const response = await fetch(url, {headers: {Accept: 'application/json'}});
    if (!response.ok) {
        throw new Error(`${response.status} ${url}`);
    }
    return response.json();
};

// Dates are handled as YYYY-MM-DD strings; noon UTC avoids timezone and DST shifts
export const addDays = (date, days) => {
    const value = new Date(`${date}T12:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);
    return value.toISOString().slice(0, 10);
};

// Only the response to the latest request may update the state
let refreshRequest = 0;
let tripRequest = 0;

export const useTimetableStore = defineStore('timetable', {
    state: () => ({
        meta: null,
        date: '',
        time: '',
        from: null,
        to: null,
        board: null,
        journeys: null,
        routeFilter: null,
        trip: null,
        segment: null,
        legs: [],
        distanceError: false,
        loading: false,
        error: null,
    }),
    actions: {
        async init() {
            try {
                this.meta = await getJson('/api/meta');
                this.setDate(this.meta.today);
            } catch (error) {
                console.error(error);
                this.error = 'Neizdevās ielādēt sarakstu';
            }
        },
        setDate(date) {
            if (!date || !this.meta) {
                return;
            }
            const {min, max, today, now} = this.meta;
            this.date = min && date < min ? min : max && date > max ? max : date;
            this.time = this.date === today ? now : '';
            return this.refresh();
        },
        setFrom(stop) {
            this.from = stop;
            this.routeFilter = null;
            return this.refresh();
        },
        setTo(stop) {
            this.to = stop;
            return this.refresh();
        },
        swap() {
            [this.from, this.to] = [this.to, this.from];
            this.routeFilter = null;
            return this.refresh();
        },
        async refresh() {
            const request = ++refreshRequest;
            this.closeTrip();
            this.board = null;
            this.journeys = null;
            this.error = null;
            this.loading = false;

            if (!this.from || !this.date) {
                return;
            }

            this.loading = true;
            try {
                if (this.to) {
                    const params = new URLSearchParams({from: this.from.id, to: this.to.id, date: this.date});
                    const journeys = await getJson(`/api/journeys?${params}`);
                    if (request === refreshRequest) this.journeys = journeys;
                } else {
                    const board = await getJson(`/api/stops/${this.from.id}?date=${this.date}`);
                    if (request === refreshRequest) this.board = board;
                }
            } catch (error) {
                console.error(error);
                if (request === refreshRequest) this.error = 'Neizdevās ielādēt reisus';
            } finally {
                if (request === refreshRequest) this.loading = false;
            }
        },
        closeTrip() {
            tripRequest++;
            this.trip = null;
            this.segment = null;
            this.legs = [];
            this.distanceError = false;
        },
        /**
         * @param {number} tripId
         * @param {{from: number, to: number|null}} segment stop sequences to highlight
         */
        async openTrip(tripId, segment) {
            this.closeTrip();
            const request = tripRequest;
            try {
                const trip = await getJson(`/api/trips/${tripId}`);
                if (request !== tripRequest) return;
                this.trip = trip;
                this.segment = segment;
            } catch (error) {
                console.error(error);
                this.error = 'Neizdevās ielādēt reisu';
                return;
            }

            // Road distances come from the paid Directions API, so only for a chosen journey
            if (segment.to === null) return;

            try {
                const directions = await getJson(`/api/trips/directions/${tripId}`);
                if (request === tripRequest) this.legs = directions.legs ?? [];
            } catch (error) {
                console.error(error);
                if (request === tripRequest) this.distanceError = true;
            }
        },
    },
    getters: {
        fromIndex(state) {
            return state.trip?.stops.findIndex(stop => stop.sequence === state.segment?.from) ?? -1;
        },
        toIndex(state) {
            return state.trip?.stops.findIndex(stop => stop.sequence === state.segment?.to) ?? -1;
        },
        // Road kilometres between the chosen stops, or null when unknown
        segmentDistance() {
            if (!this.distances || this.fromIndex < 0 || this.toIndex < 0) return null;
            return Math.round((this.distances[this.toIndex] - this.distances[this.fromIndex]) * 100) / 100;
        },
        // Kilometres from the first stop to each stop, or null without matching directions
        distances(state) {
            if (!state.trip || state.legs.length !== state.trip.stops.length - 1) return null;
            let total = 0;
            return [0, ...state.legs.map(leg => total += leg.distance.value / 1000)];
        },
    },
});
