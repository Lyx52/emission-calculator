<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class GtfsImporter
{
    /** Stops with the same name closer than this are treated as one place */
    private const GROUP_RADIUS_METERS = 400;

    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    private ZipArchive $zip;

    /**
     * Replace all timetable data with the contents of a GTFS zip.
     * Runs in one transaction, so a failed import leaves the old data in place.
     *
     * @return array<string, int> imported row counts
     */
    public function import(string $zipPath): array
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Cannot open GTFS zip: {$zipPath}");
        }

        try {
            foreach (['stops.txt', 'routes.txt', 'trips.txt', 'stop_times.txt'] as $required) {
                if ($this->zip->locateName($required) === false) {
                    throw new RuntimeException("GTFS zip is missing {$required}");
                }
            }
            if ($this->zip->locateName('calendar.txt') === false && $this->zip->locateName('calendar_dates.txt') === false) {
                throw new RuntimeException('GTFS zip has neither calendar.txt nor calendar_dates.txt');
            }

            return DB::transaction(fn () => $this->replaceData());
        } finally {
            $this->zip->close();
        }
    }

    private function replaceData(): array
    {
        // cached_direction_legs is keyed by stop positions and deliberately survives imports
        $tables = [
            'bus_stop_times', 'bus_trips', 'bus_routes', 'bus_stops', 'bus_stop_groups',
            'bus_calendars', 'bus_calendar_dates', 'bus_shape_lines', 'bus_shapes',
        ];
        foreach ($tables as $table) {
            DB::table($table)->delete();
        }

        $routeNames = [];
        $counts['routes'] = $this->insert('bus_routes', (function () use (&$routeNames) {
            foreach ($this->rows('routes.txt') as $row) {
                $routeNames[(int) $row['route_id']] = $row['route_long_name'] ?: $row['route_short_name'];
                yield [
                    'id' => (int) $row['route_id'],
                    'agency_id' => $this->integer($row['agency_id'] ?? ''),
                    'route_short_name' => $row['route_short_name'] ?? '',
                    'route_long_name' => $row['route_long_name'] ?? '',
                    'route_desc' => $row['route_desc'] ?? '',
                    'route_type' => $this->integer($row['route_type'] ?? ''),
                ];
            }
        })());

        $tripRoutes = [];
        $shapeIds = [];
        $counts['trips'] = $this->insert('bus_trips', (function () use (&$tripRoutes, &$shapeIds) {
            foreach ($this->rows('trips.txt') as $row) {
                $tripRoutes[(int) $row['trip_id']] = (int) $row['route_id'];
                $shapeId = $this->integer($row['shape_id'] ?? '');
                if ($shapeId !== null) {
                    $shapeIds[$shapeId] = true;
                }
                yield [
                    'id' => (int) $row['trip_id'],
                    'route_id' => (int) $row['route_id'],
                    'service_id' => (int) $row['service_id'],
                    'shape_id' => $shapeId,
                    'trip_short_name' => $row['trip_short_name'] ?? '',
                ];
            }
        })());

        $stopRoutes = [];
        $counts['stop_times'] = $this->insert('bus_stop_times', (function () use (&$stopRoutes, &$tripRoutes) {
            foreach ($this->rows('stop_times.txt') as $row) {
                $tripId = (int) $row['trip_id'];
                $stopId = (int) $row['stop_id'];
                if (isset($tripRoutes[$tripId])) {
                    $stopRoutes[$stopId][$tripRoutes[$tripId]] = true;
                }
                yield [
                    'trip_id' => $tripId,
                    'stop_id' => $stopId,
                    'stop_sequence' => (int) $row['stop_sequence'],
                    'arrival_time' => $row['arrival_time'] ?: null,
                    'departure_time' => $row['departure_time'] ?: null,
                    'arrival_seconds' => $this->seconds($row['arrival_time']),
                    'departure_seconds' => $this->seconds($row['departure_time']),
                    'pickup_type' => (int) ($row['pickup_type'] ?? 0),
                    'drop_off_type' => (int) ($row['drop_off_type'] ?? 0),
                ];
            }
        })());

        [$counts['stops'], $counts['stop_groups']] = $this->importStops($stopRoutes, $routeNames);
        [$counts['calendars'], $counts['calendar_dates']] = $this->importCalendar();
        $counts['shapes'] = $this->importShapes($shapeIds);

        foreach (['routes', 'trips', 'stop_times', 'stops'] as $key) {
            if ($counts[$key] === 0) {
                throw new RuntimeException("GTFS feed contains no {$key}");
            }
        }

        return $counts;
    }

    private function importStops(array $stopRoutes, array $routeNames): array
    {
        $byName = [];
        foreach ($this->rows('stops.txt') as $row) {
            $byName[$row['stop_name']][] = $row;
        }

        $stops = [];
        $groups = [];
        foreach ($byName as $name => $sameName) {
            foreach ($this->cluster($sameName) as $members) {
                $groupId = min(array_map(fn ($stop) => (int) $stop['stop_id'], $members));

                $routes = [];
                foreach ($members as $stop) {
                    $routes += $stopRoutes[(int) $stop['stop_id']] ?? [];
                }
                $names = array_values(array_unique(array_filter(
                    array_map(fn ($id) => $routeNames[$id] ?? '', array_keys($routes))
                )));
                sort($names);
                $hint = implode(' · ', array_slice($names, 0, 3))
                    . (count($names) > 3 ? ' +' . (count($names) - 3) : '');

                $groups[] = [
                    'id' => $groupId,
                    'name' => (string) $name,
                    'search_name' => self::normalize((string) $name),
                    'search_text' => self::normalize($name . ' ' . implode(' ', $names)),
                    'hint' => mb_substr($hint, 0, 500),
                    'lat' => array_sum(array_column($members, 'stop_lat')) / count($members),
                    'lon' => array_sum(array_column($members, 'stop_lon')) / count($members),
                ];

                foreach ($members as $stop) {
                    $stops[] = [
                        'id' => (int) $stop['stop_id'],
                        'group_id' => $groupId,
                        'stop_code' => $this->integer($stop['stop_code'] ?? ''),
                        'stop_name' => (string) $name,
                        'stop_desc' => $stop['stop_desc'] ?? '',
                        'stop_lat' => (float) $stop['stop_lat'],
                        'stop_lon' => (float) $stop['stop_lon'],
                        'zone_id' => $this->integer($stop['zone_id'] ?? ''),
                    ];
                }
            }
        }

        return [$this->insert('bus_stops', $stops), $this->insert('bus_stop_groups', $groups)];
    }

    /** Single-linkage clustering of stop records by distance */
    private function cluster(array $stops): array
    {
        $clusters = [];
        foreach ($stops as $stop) {
            $merged = [$stop];
            foreach ($clusters as $key => $members) {
                foreach ($members as $member) {
                    if ($this->meters($stop, $member) <= self::GROUP_RADIUS_METERS) {
                        array_push($merged, ...$members);
                        unset($clusters[$key]);
                        break;
                    }
                }
            }
            $clusters[] = $merged;
        }

        return array_values($clusters);
    }

    private function meters(array $a, array $b): float
    {
        $latA = deg2rad((float) $a['stop_lat']);
        $latB = deg2rad((float) $b['stop_lat']);
        $x = deg2rad((float) $b['stop_lon'] - (float) $a['stop_lon']) * cos(($latA + $latB) / 2);

        return 6371000 * hypot($x, $latB - $latA);
    }

    private function importCalendar(): array
    {
        $calendars = $this->insert('bus_calendars', (function () {
            foreach ($this->rows('calendar.txt') as $row) {
                $record = [
                    'service_id' => (int) $row['service_id'],
                    'start_date' => $this->date($row['start_date']),
                    'end_date' => $this->date($row['end_date']),
                ];
                foreach (self::DAYS as $day) {
                    $record[$day] = (int) $row[$day];
                }
                yield $record;
            }
        })());

        $dates = $this->insert('bus_calendar_dates', (function () {
            foreach ($this->rows('calendar_dates.txt') as $row) {
                yield [
                    'service_id' => (int) $row['service_id'],
                    'date' => $this->date($row['date']),
                    'exception_type' => (int) $row['exception_type'],
                ];
            }
        })());

        if ($calendars + $dates === 0) {
            throw new RuntimeException('GTFS feed contains no service dates');
        }

        return [$calendars, $dates];
    }

    private function importShapes(array $wanted): int
    {
        // 16 bytes per point keeps millions of points within a modest memory limit
        $points = [];
        foreach ($this->rows('shapes.txt') as $row) {
            $id = (int) $row['shape_id'];
            if (!isset($wanted[$id])) {
                continue;
            }
            $points[$id] ??= '';
            $points[$id] .= pack(
                'NNNN',
                (int) $row['shape_pt_sequence'],
                (int) round(((float) $row['shape_pt_lat'] + 90) * 1e5),
                (int) round(((float) $row['shape_pt_lon'] + 180) * 1e5),
                0,
            );
        }

        $count = 0;
        $batch = [];
        foreach (array_keys($points) as $id) {
            $line = [];
            foreach (str_split($points[$id], 16) as $chunk) {
                $line[] = array_values(unpack('Nseq/Nlat/Nlon', $chunk));
            }
            unset($points[$id]);
            usort($line, fn ($a, $b) => $a[0] <=> $b[0]);

            $batch[] = ['shape_id' => $id, 'polyline' => $this->encodePolyline($line)];
            if (count($batch) === 50) {
                $count += $this->insert('bus_shape_lines', $batch);
                $batch = [];
            }
        }

        return $count + $this->insert('bus_shape_lines', $batch);
    }

    /** Google's encoded polyline format, precision 5 */
    private function encodePolyline(array $line): string
    {
        $result = '';
        $previous = [0, 0];
        foreach ($line as [, $lat, $lon]) {
            $current = [$lat - 9000000, $lon - 18000000];
            foreach ([0, 1] as $axis) {
                $delta = $current[$axis] - $previous[$axis];
                $value = $delta < 0 ? ~($delta << 1) : $delta << 1;
                while ($value >= 0x20) {
                    $result .= chr((0x20 | ($value & 0x1f)) + 63);
                    $value >>= 5;
                }
                $result .= chr($value + 63);
            }
            $previous = $current;
        }

        return $result;
    }

    /**
     * Rows of a file in the zip, keyed by header. The ATD feed starts with a BOM
     * and puts a space after every comma, including before quoted values.
     */
    private function rows(string $file): Generator
    {
        if ($this->zip->locateName($file) === false) {
            return;
        }
        $stream = $this->zip->getStream($file);

        try {
            $header = null;
            while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                $values = array_map(fn ($value) => trim((string) $value), $values);
                if ($header === null) {
                    $values[0] = trim(preg_replace('/^\xEF\xBB\xBF/', '', $values[0]));
                    $header = $values;
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw new RuntimeException("Malformed row in {$file}: " . implode(',', $values));
                }
                yield array_combine($header, $values);
            }
        } finally {
            fclose($stream);
        }
    }

    private function insert(string $table, iterable $rows): int
    {
        $count = 0;
        $batch = [];
        foreach ($rows as $row) {
            $batch[] = $row;
            $count++;
            if (count($batch) === 1000) {
                DB::table($table)->insert($batch);
                $batch = [];
            }
        }
        if ($batch) {
            DB::table($table)->insert($batch);
        }

        return $count;
    }

    private function integer(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }

    private function seconds(string $time): ?int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', $time, $m)) {
            return null;
        }

        return $m[1] * 3600 + $m[2] * 60 + $m[3];
    }

    private function date(string $value): string
    {
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            throw new RuntimeException("Invalid GTFS date: {$value}");
        }

        return "{$m[1]}-{$m[2]}-{$m[3]}";
    }

    /** Lower case without diacritics, so "riga" finds "Rīga" on any database */
    public static function normalize(string $value): string
    {
        return Str::lower(Str::ascii($value));
    }
}
