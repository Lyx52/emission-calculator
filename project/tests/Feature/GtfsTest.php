<?php

namespace Tests\Feature;

use App\Models\CachedStopDirections;
use App\Services\GtfsImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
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

    public function test_reimport_replaces_data_and_clears_cached_directions(): void
    {
        CachedStopDirections::create(['trip_id' => 1, 'response' => []]);

        $counts = app(GtfsImporter::class)->import($this->feed());

        $this->assertSame(6, $counts['stops']);
        $this->assertSame(5, $counts['stop_groups']);
        $this->assertSame(6, DB::table('bus_stops')->count());
        $this->assertSame(0, CachedStopDirections::count());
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
