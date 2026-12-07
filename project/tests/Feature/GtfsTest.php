<?php

namespace Tests\Feature;

use App\Services\GoogleMapsDirectionsService;
use App\Services\GtfsImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** 2026-12-07 is a Monday */
class GtfsTest extends TestCase
{
    use RefreshDatabase;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(GtfsImporter::class)->import($this->feed());
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    public function test_both_sides_of_a_road_are_one_stop_but_distant_namesakes_are_not(): void
    {
        $results = $this->getJson('/api/stops/query?query=skola')->assertOk()->json();

        $this->assertSame([1, 3], collect($results)->pluck('id')->sort()->values()->all());
        $this->assertSame('Alūksne-Skola', collect($results)->firstWhere('id', 3)['hint']);
    }

    public function test_search_ignores_diacritics_and_accepts_a_route_word(): void
    {
        $this->getJson('/api/stops/query?query=rigas')->assertJsonPath('0.name', 'Rīgas AO');
        $this->getJson('/api/stops/query?query=skola+aluksne')->assertJsonCount(1)->assertJsonPath('0.id', 3);
    }

    public function test_destination_search_only_offers_later_stops_without_repeats(): void
    {
        $this->getJson('/api/stops/query?query=centrs&from=1')->assertJsonCount(1)->assertJsonPath('0.id', 5);
        $this->getJson('/api/stops/query?query=skola&from=5')->assertJsonCount(1)->assertJsonPath('0.id', 1);
        $this->getJson('/api/stops/query?query=skola&from=1')->assertJsonCount(0);
    }

    public function test_journeys_follow_travel_direction(): void
    {
        $this->assertSame(['08:00>09:00', '23:50>00:50'], $this->journeys(1, 5, '2026-12-07'));
        $this->assertSame(['10:00>11:00'], $this->journeys(5, 1, '2026-12-07'));
    }

    public function test_calendar_exceptions_remove_and_add_dates(): void
    {
        $this->assertSame([], $this->journeys(1, 5, '2026-12-09'));
        $this->assertSame(['08:00>09:00'], $this->journeys(1, 5, '2026-12-12'));
        $this->assertSame([], $this->journeys(1, 5, '2026-12-13'));
    }

    public function test_departures_after_midnight_belong_to_the_next_calendar_date(): void
    {
        $this->assertSame(['08:30>09:00'], $this->journeys(4, 5, '2026-12-07'));
        $this->assertSame(['00:20>00:50', '08:30>09:00'], $this->journeys(4, 5, '2026-12-08'));
    }

    public function test_stop_board_lists_routes_and_departures_but_not_arrivals(): void
    {
        $this->getJson('/api/stops/5?date=2026-12-07')
            ->assertOk()
            ->assertJsonCount(1, 'routes')
            ->assertJsonCount(1, 'departures')
            ->assertJsonPath('departures.0.departure', '10:00')
            ->assertJsonPath('departures.0.destination', 'Skola');
    }

    public function test_trip_has_ordered_stops_and_an_encoded_shape(): void
    {
        $this->getJson('/api/trips/1')
            ->assertOk()
            ->assertJsonPath('stops.0.name', 'Skola')
            ->assertJsonPath('stops.2.name', 'Centrs')
            // Reference value from Google's polyline algorithm documentation
            ->assertJsonPath('polyline', '_p~iF~ps|U_ulLnnqC_mqNvxq`@');
        $this->getJson('/api/trips/999')->assertNotFound();
    }

    public function test_meta_reports_latvian_time_and_feed_range(): void
    {
        $this->travelTo('2026-12-07 22:30:00 UTC');

        $this->getJson('/api/meta')->assertExactJson([
            'today' => '2026-12-08', 'now' => '00:30', 'min' => '2026-12-01', 'max' => '2026-12-31',
        ]);
    }

    public function test_reimport_replaces_data(): void
    {
        $counts = app(GtfsImporter::class)->import($this->feed());

        $this->assertSame(6, $counts['stops']);
        $this->assertSame(5, $counts['stop_groups']);
        $this->assertSame(6, DB::table('bus_stops')->count());
    }

    public function test_directions_are_requested_once_and_survive_a_reimport(): void
    {
        $this->fakeGoogle();

        $this->getJson('/api/trips/directions/1')
            ->assertOk()
            ->assertJsonCount(2, 'legs')
            ->assertJsonPath('legs.0.start_address', '56.00000,24.00000')
            ->assertJsonPath('legs.1.end_address', '56.20000,24.20000')
            ->assertJsonMissingPath('legs.0.steps');
        app(GtfsImporter::class)->import($this->feed());
        $this->getJson('/api/trips/directions/1')->assertOk()->assertJsonCount(2, 'legs');
        // Trip 3 is another trip along the same stops
        $this->getJson('/api/trips/directions/3')->assertOk()->assertJsonCount(2, 'legs');

        Http::assertSentCount(1);
    }

    public function test_only_legs_not_seen_before_are_requested(): void
    {
        $this->fakeGoogle();
        $this->getJson('/api/trips/directions/1')->assertOk();

        // Trip 1 now continues to a further stop: the first two legs are already known
        app(GtfsImporter::class)->import($this->feed(['stop_times.txt' => <<<CSV
            trip_id, arrival_time, departure_time, stop_id, stop_sequence
            1, 08:00:00, 08:00:00, 1, 1
            1, 08:30:00, 08:30:00, 4, 2
            1, 09:00:00, 09:00:00, 5, 3
            1, 09:30:00, 09:30:00, 6, 4
            CSV]));
        $this->getJson('/api/trips/directions/1')->assertOk()->assertJsonCount(3, 'legs');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['origin'] === '56.20000,24.20000'
            && $request['destination'] === '57.40000,27.00000'
            && !isset($request['waypoints']));
    }

    public function test_long_trips_are_split_to_fit_the_waypoint_limit(): void
    {
        $this->fakeGoogle();
        $stops = "stop_id, stop_name, stop_lat, stop_lon\n";
        $times = "trip_id, arrival_time, departure_time, stop_id, stop_sequence\n";
        foreach (range(1, 60) as $i) {
            $stops .= "{$i}, Stop {$i}, " . (56 + $i / 100) . ", 24.0\n";
            $times .= "1, 08:00:00, 08:00:00, {$i}, {$i}\n";
        }
        app(GtfsImporter::class)->import($this->feed(['stops.txt' => $stops, 'stop_times.txt' => $times]));

        $this->getJson('/api/trips/directions/1')->assertOk()->assertJsonCount(59, 'legs');

        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => substr_count($request['waypoints'] ?? '', '|') === 22);
    }

    public function test_each_cached_leg_expires_thirty_days_after_it_was_fetched(): void
    {
        $this->fakeGoogle();
        $this->travelTo('2026-12-07 12:00:00');
        $this->getJson('/api/trips/directions/1')->assertOk();

        // Using the cache does not extend it
        $this->travelTo('2027-01-06 11:59:00');
        $this->getJson('/api/trips/directions/1')->assertOk();
        Http::assertSentCount(1);

        // One leg was fetched later than the other: only the older one is asked for again
        DB::table('cached_direction_legs')
            ->where('pair', '56.10000,24.10000>56.20000,24.20000')
            ->update(['updated_at' => '2026-12-20 12:00:00']);
        $this->travelTo('2027-01-06 12:01:00');
        $this->getJson('/api/trips/directions/1')->assertOk()->assertJsonCount(2, 'legs');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['destination'] === '56.10000,24.10000' && !isset($request['waypoints']));

        // The refreshed leg starts a new thirty days
        $this->getJson('/api/trips/directions/1')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_pruning_removes_only_expired_legs(): void
    {
        $this->fakeGoogle();
        $this->travelTo('2026-12-07 12:00:00');
        $this->getJson('/api/trips/directions/1')->assertOk();
        $this->travelTo('2026-12-20 12:00:00');
        $this->getJson('/api/trips/directions/4')->assertOk();

        $this->travelTo('2027-01-06 12:00:00');

        $this->assertSame(2, GoogleMapsDirectionsService::prune());
        $this->assertSame(['57.00000,27.00000>57.40000,27.00000'], DB::table('cached_direction_legs')->pluck('pair')->all());
    }

    public function test_a_refused_directions_request_is_not_cached(): void
    {
        Http::fake(['*' => Http::response(['status' => 'OVER_QUERY_LIMIT', 'routes' => []])]);

        $this->getJson('/api/trips/directions/1')->assertStatus(502);
        $this->getJson('/api/trips/directions/999')->assertStatus(502);

        $this->assertSame(0, DB::table('cached_direction_legs')->count());
        Http::assertSentCount(1);
    }

    /** Answers like the Directions API, using the requested points as addresses */
    private function fakeGoogle(): void
    {
        Http::fake(function ($request) {
            $points = array_values(array_filter([
                $request['origin'],
                ...explode('|', $request['waypoints'] ?? ''),
                $request['destination'],
            ]));

            return Http::response(['status' => 'OK', 'routes' => [['legs' => array_map(fn ($i) => [
                'distance' => ['value' => 1000],
                'start_address' => $points[$i],
                'end_address' => $points[$i + 1],
                'steps' => [['polyline' => ['points' => 'x']]],
            ], range(0, count($points) - 2))]]]);
        });
    }

    public function test_a_broken_feed_leaves_existing_data_alone(): void
    {
        try {
            app(GtfsImporter::class)->import($this->feed(['calendar.txt' => "service_id, monday\n1, 1\n"]));
            $this->fail('Import should have failed');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        $this->assertSame(6, DB::table('bus_stops')->count());
        $this->assertSame(4, DB::table('bus_calendars')->count());
    }

    private function journeys(int $from, int $to, string $date): array
    {
        return collect($this->getJson("/api/journeys?from={$from}&to={$to}&date={$date}")->assertOk()->json())
            ->map(fn ($journey) => "{$journey['departure']}>{$journey['arrival']}")
            ->all();
    }

    /** A tiny feed in the ATD layout: BOM and a space after each comma */
    private function feed(array $override = []): string
    {
        $days = 'monday, tuesday, wednesday, thursday, friday, saturday, sunday';
        $files = $override + [
            'routes.txt' => <<<CSV
                route_id, agency_id, route_short_name, route_long_name, route_desc, route_type
                100, 1, 7001, "Rīga-Ogre", , 3
                200, 1, 7002, "Alūksne-Skola", , 3
                CSV,
            'stops.txt' => <<<CSV
                stop_id, stop_code, stop_name, stop_desc, stop_lat, stop_lon, zone_id
                1, 10, "Skola", , 56.0000, 24.0000, 1
                2, 10, "Skola", , 56.0002, 24.0002, 2
                3, 11, "Skola", , 57.0000, 27.0000, 3
                4, 12, "Rīgas AO", , 56.1000, 24.1000, 4
                5, 13, "Centrs", , 56.2000, 24.2000, 5
                6, 14, "Alūksne", , 57.4000, 27.0000, 6
                CSV,
            'trips.txt' => <<<CSV
                route_id, service_id, trip_id, trip_short_name, shape_id
                100, 1, 1, , 7
                100, 2, 2, ,
                100, 3, 3, ,
                200, 4, 4, ,
                CSV,
            'stop_times.txt' => <<<CSV
                trip_id, arrival_time, departure_time, stop_id, stop_sequence, pickup_type, drop_off_type
                1, 08:00:00, 08:00:00, 1, 1, 0, 0
                1, 08:30:00, 08:30:00, 4, 2, 0, 0
                1, 09:00:00, 09:00:00, 5, 3, 0, 0
                2, 10:00:00, 10:00:00, 5, 1, 0, 0
                2, 10:30:00, 10:30:00, 4, 2, 0, 0
                2, 11:00:00, 11:00:00, 2, 3, 0, 0
                3, 23:50:00, 23:50:00, 1, 1, 0, 0
                3, 24:20:00, 24:20:00, 4, 2, 0, 0
                3, 24:50:00, 24:50:00, 5, 3, 0, 0
                4, 07:00:00, 07:00:00, 3, 1, 0, 0
                4, 07:30:00, 07:30:00, 6, 2, 0, 0
                CSV,
            'calendar.txt' => <<<CSV
                service_id, {$days}, start_date, end_date
                1, 1, 1, 1, 1, 1, 0, 0, 20261201, 20261231
                2, 1, 1, 1, 1, 1, 1, 1, 20261201, 20261231
                3, 1, 0, 0, 0, 0, 0, 0, 20261201, 20261231
                4, 1, 1, 1, 1, 1, 1, 1, 20261201, 20261231
                CSV,
            'calendar_dates.txt' => <<<CSV
                service_id, date, exception_type
                1, 20261209, 2
                1, 20261212, 1
                CSV,
            // Deliberately out of order
            'shapes.txt' => <<<CSV
                shape_id, shape_pt_lat, shape_pt_lon, shape_pt_sequence
                7, 43.252, -126.453, 3
                7, 38.5, -120.2, 1
                7, 40.7, -120.95, 2
                CSV,
        ];

        $path = tempnam(sys_get_temp_dir(), 'gtfs-test');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, "\xEF\xBB\xBF" . $content);
        }
        $zip->close();

        return $this->files[] = $path;
    }
}
