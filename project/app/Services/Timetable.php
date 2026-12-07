<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Timetable
{
    public const TIMEZONE = 'Europe/Riga';

    private const DAY = 86400;

    /** Service ids running on a date: weekly calendar, minus removals, plus additions */
    public function activeServices(CarbonImmutable $date): Builder
    {
        $day = $date->toDateString();

        $weekly = DB::table('bus_calendars')
            ->select('service_id')
            ->where(strtolower($date->englishDayOfWeek), 1)
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->whereNotIn('service_id', DB::table('bus_calendar_dates')
                ->select('service_id')
                ->whereDate('date', $day)
                ->where('exception_type', 2));

        return DB::table('bus_calendar_dates')
            ->select('service_id')
            ->whereDate('date', $day)
            ->where('exception_type', 1)
            ->union($weekly);
    }

    /** Stop search returning one result per real-world stop */
    public function searchStops(string $query, ?int $fromGroup = null, int $limit = 30): Collection
    {
        $words = preg_split('/\s+/', trim(str_replace(['%', '_'], ' ', GtfsImporter::normalize($query))), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            return collect();
        }

        $search = DB::table('bus_stop_groups as g')
            ->select(['g.id', 'g.name', 'g.hint', 'g.lat', 'g.lon'])
            // The first word names the stop; further words may name a route, e.g. "skola ogre"
            ->where('g.search_name', 'like', "%{$words[0]}%");

        foreach (array_slice($words, 1) as $word) {
            $search->where('g.search_text', 'like', "%{$word}%");
        }

        if ($fromGroup !== null) {
            // Only stops that some trip reaches after leaving the origin
            $reachable = DB::table('bus_stops as origin')
                ->join('bus_stop_times as a', 'a.stop_id', '=', 'origin.id')
                ->join('bus_stop_times as b', function ($join) {
                    $join->on('b.trip_id', '=', 'a.trip_id')->on('b.stop_sequence', '>', 'a.stop_sequence');
                })
                ->join('bus_stops as destination', 'destination.id', '=', 'b.stop_id')
                ->where('origin.group_id', $fromGroup)
                ->select('destination.group_id');

            $search->whereIn('g.id', $reachable)->where('g.id', '!=', $fromGroup);
        }

        return $search
            ->orderByRaw('CASE WHEN g.search_name = ? THEN 0 WHEN g.search_name LIKE ? THEN 1 ELSE 2 END', [
                implode(' ', $words), "{$words[0]}%",
            ])
            ->orderBy('g.name')
            ->orderBy('g.hint')
            ->limit($limit)
            ->get();
    }

    public function routesAtStop(int $group): Collection
    {
        return DB::table('bus_stops as s')
            ->join('bus_stop_times as st', 'st.stop_id', '=', 's.id')
            ->join('bus_trips as t', 't.id', '=', 'st.trip_id')
            ->join('bus_routes as r', 'r.id', '=', 't.route_id')
            ->where('s.group_id', $group)
            ->select(['r.id', 'r.route_short_name as code', 'r.route_long_name as name'])
            ->distinct()
            ->orderBy('r.route_long_name')
            ->get();
    }

    /** Departures from a stop on a calendar date, including overnight trips of the previous day */
    public function departures(int $group, CarbonImmutable $date): Collection
    {
        return $this->onDate($date, function (Builder $services, int $earliest, int $before) use ($group) {
            return DB::table('bus_stops as s')
                ->join('bus_stop_times as st', 'st.stop_id', '=', 's.id')
                ->join('bus_trips as t', 't.id', '=', 'st.trip_id')
                ->join('bus_routes as r', 'r.id', '=', 't.route_id')
                ->where('s.group_id', $group)
                ->where('st.pickup_type', '!=', 1)
                ->whereIn('t.service_id', $services)
                ->where('st.departure_seconds', '>=', $earliest)
                ->where('st.departure_seconds', '<', $before)
                // The last stop of a trip is an arrival, not a departure
                ->whereExists(fn (Builder $later) => $later->from('bus_stop_times as n')
                    ->whereColumn('n.trip_id', 'st.trip_id')
                    ->whereColumn('n.stop_sequence', '>', 'st.stop_sequence'))
                ->select([
                    't.id as trip_id', 'r.id as route_id', 'r.route_short_name as route_code',
                    'r.route_long_name as route_name', 'st.departure_seconds', 'st.stop_sequence',
                ])
                ->selectSub(DB::table('bus_stop_times as last')
                    ->join('bus_stops as ls', 'ls.id', '=', 'last.stop_id')
                    ->whereColumn('last.trip_id', 'st.trip_id')
                    ->orderByDesc('last.stop_sequence')
                    ->limit(1)
                    ->select('ls.stop_name'), 'destination');
        })->map(function ($row) {
            $row->departure = $this->clock($row->departure_seconds);
            return $row;
        })->sortBy([['departure_seconds', 'asc'], ['route_name', 'asc']])->values();
    }

    /** Direct trips from one stop to a later one on a calendar date */
    public function journeys(int $from, int $to, CarbonImmutable $date): Collection
    {
        return $this->onDate($date, function (Builder $services, int $earliest, int $before) use ($from, $to) {
            return DB::table('bus_stops as origin')
                ->join('bus_stop_times as a', 'a.stop_id', '=', 'origin.id')
                ->join('bus_stop_times as b', function ($join) {
                    $join->on('b.trip_id', '=', 'a.trip_id')->on('b.stop_sequence', '>', 'a.stop_sequence');
                })
                ->join('bus_stops as destination', 'destination.id', '=', 'b.stop_id')
                ->join('bus_trips as t', 't.id', '=', 'a.trip_id')
                ->join('bus_routes as r', 'r.id', '=', 't.route_id')
                ->where('origin.group_id', $from)
                ->where('destination.group_id', $to)
                ->where('a.pickup_type', '!=', 1)
                ->where('b.drop_off_type', '!=', 1)
                ->whereIn('t.service_id', $services)
                ->where('a.departure_seconds', '>=', $earliest)
                ->where('a.departure_seconds', '<', $before)
                ->select([
                    't.id as trip_id', 'r.route_short_name as route_code', 'r.route_long_name as route_name',
                    'a.departure_seconds', 'b.arrival_seconds',
                    'a.stop_sequence as from_sequence', 'b.stop_sequence as to_sequence',
                ]);
        })
            // A trip that passes a stop twice is listed once, with the shortest ride
            ->sortBy([['from_sequence', 'desc'], ['to_sequence', 'asc']])
            ->unique(fn ($row) => "{$row->trip_id}:{$row->service_date}")
            ->map(function ($row) {
                $row->departure = $this->clock($row->departure_seconds);
                $row->arrival = $this->clock($row->arrival_seconds);
                return $row;
            })
            ->sortBy([['departure_seconds', 'asc'], ['arrival', 'asc']])
            ->values();
    }

    public function trip(int $tripId): ?array
    {
        $trip = DB::table('bus_trips as t')
            ->join('bus_routes as r', 'r.id', '=', 't.route_id')
            ->leftJoin('bus_shape_lines as l', 'l.shape_id', '=', 't.shape_id')
            ->where('t.id', $tripId)
            ->first(['t.id', 'r.route_short_name as route_code', 'r.route_long_name as route_name', 'l.polyline']);

        if (!$trip) {
            return null;
        }

        $stops = DB::table('bus_stop_times as st')
            ->join('bus_stops as s', 's.id', '=', 'st.stop_id')
            ->where('st.trip_id', $tripId)
            ->orderBy('st.stop_sequence')
            ->get([
                'st.stop_sequence as sequence', 's.group_id', 's.stop_name as name', 's.stop_lat as lat',
                's.stop_lon as lon', 'st.arrival_seconds', 'st.departure_seconds',
            ])
            ->map(function ($stop) {
                $stop->arrival = $this->clock($stop->arrival_seconds);
                $stop->departure = $this->clock($stop->departure_seconds);
                return $stop;
            });

        return [...(array) $trip, 'stops' => $stops];
    }

    /** First and last date the imported feed has service for */
    public function dateRange(): array
    {
        $from = array_filter([
            DB::table('bus_calendars')->min('start_date'),
            DB::table('bus_calendar_dates')->min('date'),
        ]);
        $to = array_filter([
            DB::table('bus_calendars')->max('end_date'),
            DB::table('bus_calendar_dates')->max('date'),
        ]);

        return [
            'min' => $from ? substr(min($from), 0, 10) : null,
            'max' => $to ? substr(max($to), 0, 10) : null,
        ];
    }

    /**
     * Rows departing on a calendar date: the date's own services before 24:00, plus the
     * previous day's services departing at 24:00 or later. Returned times are relative
     * to the requested date.
     *
     * @param callable(Builder $services, int $earliest, int $before): Builder $query
     */
    private function onDate(CarbonImmutable $date, callable $query): Collection
    {
        $rows = collect();
        foreach ([[$date, 0], [$date->subDay(), self::DAY]] as [$serviceDate, $offset]) {
            foreach ($query($this->activeServices($serviceDate), $offset, $offset + self::DAY)->get() as $row) {
                $row->service_date = $serviceDate->toDateString();
                $row->departure_seconds -= $offset;
                if (isset($row->arrival_seconds)) {
                    $row->arrival_seconds -= $offset;
                }
                $rows->push($row);
            }
        }

        return $rows;
    }

    private function clock(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($seconds, 3600) % 24, intdiv($seconds, 60) % 60);
    }
}
