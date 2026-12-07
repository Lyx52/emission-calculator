<?php

namespace App\Services;

use App\Contracts\GoogleMapsDirectionsContract;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Road directions along a trip's stops. Every leg between two consecutive stops is cached
 * on its own and expires on its own, so Google is only asked about stretches that are
 * new or have expired.
 */
class GoogleMapsDirectionsService implements GoogleMapsDirectionsContract
{
    /** The API takes 25 waypoints; 24 legs need 23 of them */
    private const MAX_LEGS_PER_REQUEST = 24;

    public function getDirectionsForTrip(int $tripId): ?array
    {
        $points = DB::table('bus_stop_times as st')
            ->join('bus_stops as s', 's.id', '=', 'st.stop_id')
            ->where('st.trip_id', $tripId)
            ->orderBy('st.stop_sequence')
            ->get(['s.stop_lat', 's.stop_lon'])
            ->map(fn ($stop) => sprintf('%.5F,%.5F', $stop->stop_lat, $stop->stop_lon))
            ->all();

        if (count($points) < 2) {
            return null;
        }

        $pairs = [];
        for ($i = 0; $i < count($points) - 1; $i++) {
            $pairs[$i] = "{$points[$i]}>{$points[$i + 1]}";
        }

        $legs = DB::table('cached_direction_legs')
            ->whereIn('pair', $pairs)
            ->where('updated_at', '>', self::expiredBefore())
            ->pluck('leg', 'pair')
            ->map(fn (string $leg) => json_decode($leg, true))
            ->all();

        while ($missing = array_keys(array_filter($pairs, fn ($pair) => !isset($legs[$pair])))) {
            // One request from the first gap to the last gap it can reach
            $start = $missing[0];
            $end = max(array_filter($missing, fn ($i) => $i < $start + self::MAX_LEGS_PER_REQUEST));

            $fetched = $this->requestLegs(array_slice($points, $start, $end - $start + 2));
            if ($fetched === null) {
                return null;
            }

            $rows = [];
            foreach ($fetched as $offset => $leg) {
                $pair = $pairs[$start + $offset];
                $legs[$pair] = $leg;
                $rows[$pair] = ['pair' => $pair, 'leg' => json_encode($leg), 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('cached_direction_legs')->upsert(array_values($rows), ['pair'], ['leg', 'updated_at']);
        }

        return ['legs' => array_map(fn ($pair) => $legs[$pair], $pairs)];
    }

    /** Deletes expired legs, including those no trip uses any more */
    public static function prune(): int
    {
        return DB::table('cached_direction_legs')
            ->where('updated_at', '<=', self::expiredBefore())
            ->delete();
    }

    private static function expiredBefore(): CarbonInterface
    {
        return now()->subDays(config('services.google.maps.cache_days'));
    }

    /**
     * @param list<string> $points "lat,lon" strings, origin first and destination last
     * @return list<array>|null one leg per consecutive pair, or null if Google gave no usable answer
     */
    private function requestLegs(array $points): ?array
    {
        $query = [
            'origin' => $points[0],
            'destination' => $points[count($points) - 1],
            'key' => config('services.google.maps.key'),
        ];
        if (count($points) > 2) {
            $query['waypoints'] = implode('|', array_slice($points, 1, -1));
        }

        try {
            $response = Http::baseUrl(config('services.google.maps.url'))
                ->timeout(30)
                ->get('/maps/api/directions/json', $query);
        } catch (ConnectionException) {
            // The exception message contains the request URL, including the API key
            Log::warning('Google Directions request failed to connect');
            return null;
        }

        $legs = $response->json('routes.0.legs');
        if ($response->json('status') !== 'OK' || !is_array($legs) || count($legs) !== count($points) - 1) {
            Log::warning('Google Directions request was not answered', [
                'http' => $response->status(),
                'status' => $response->json('status'),
                'message' => $response->json('error_message'),
            ]);
            return null;
        }

        // Keep what the page shows, not the turn-by-turn steps
        return array_map(
            fn (array $leg) => array_intersect_key($leg, array_flip(['distance', 'duration', 'start_address', 'end_address'])),
            $legs,
        );
    }
}
