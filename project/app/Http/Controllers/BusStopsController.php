<?php

namespace App\Http\Controllers;

use App\Services\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BusStopsController extends Controller
{
    public function __construct(private readonly Timetable $timetable) {}

    public function query(Request $request): JsonResponse {
        $payload = $request->validate([
            'query' => 'required|string|max:100',
            'from' => 'nullable|integer',
        ]);

        return new JsonResponse($this->timetable->searchStops(
            $payload['query'],
            isset($payload['from']) ? (int) $payload['from'] : null,
        ));
    }

    public function show(Request $request, int $group): JsonResponse {
        $payload = $request->validate(['date' => 'required|date_format:Y-m-d']);

        $stop = DB::table('bus_stop_groups')->where('id', $group)->first(['id', 'name', 'hint', 'lat', 'lon']);
        abort_if($stop === null, 404);

        return new JsonResponse([
            'stop' => $stop,
            'routes' => $this->timetable->routesAtStop($group),
            'departures' => $this->timetable->departures($group, CarbonImmutable::parse($payload['date'])),
        ]);
    }
}
