<?php

namespace App\Http\Controllers;

use App\Models\BusStop;
use App\Models\BusStopTime;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusStopsController extends Controller
{
    public function query(Request $request) {
        $payload = $request->validate([
            'query' => 'required|string',
            'from' => 'nullable|integer',
        ]);

        if (isset($payload['from'])) {
            $fromQuery = BusStopTime::query()
                ->select(['trip_id', 'stop_sequence'])
                ->where('stop_id', $payload['from']);

            $query = BusStopTime::query()
                ->leftJoinRelationship('trip.route')
                ->leftJoinRelationship('stop')
                ->leftJoinSub($fromQuery, 'tripSub', function (JoinClause $join) {
                   $join
                       ->on('tripSub.stop_sequence', '>', 'bus_stop_times.stop_sequence')
                       ->on('tripSub.trip_id', '=', 'bus_stop_times.trip_id');
                })
                ->whereNotNull('tripSub.trip_id')
                ->whereLike('bus_stops.stop_name', "%{$payload['query']}%")
                ->limit(100)
                ->selectRaw("bus_stop_times.id AS id")
                ->selectRaw("CONCAT(bus_routes.route_long_name, ' - ', bus_stops.stop_name) AS stop_full_name");
        } else {
            $query = BusStop::query()
                ->whereLike('bus_stops.stop_name', "%{$payload['query']}%")
                ->limit(100)
                ->select([
                    'bus_stops.id AS id' ,
                    'bus_stops.stop_name AS stop_full_name'
                ]);
        }

        return new JsonResponse($query
            ->pluck('stop_full_name', 'id')
            ->toArray()
        );
    }
}
