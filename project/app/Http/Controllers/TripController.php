<?php

namespace App\Http\Controllers;

use App\Facades\GoogleMapsDirections;
use App\Services\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TripController extends Controller
{
    public function __construct(private readonly Timetable $timetable) {}

    public function index(): View {
        return view('index');
    }

    /** Current Latvian time and the dates the imported timetable covers */
    public function meta(): JsonResponse {
        $now = CarbonImmutable::now(Timetable::TIMEZONE);

        return new JsonResponse([
            'today' => $now->toDateString(),
            'now' => $now->format('H:i'),
            ...$this->timetable->dateRange(),
        ]);
    }

    public function journeys(Request $request): JsonResponse {
        $payload = $request->validate([
            'from' => 'required|integer',
            'to' => 'required|integer',
            'date' => 'required|date_format:Y-m-d',
        ]);

        return new JsonResponse($this->timetable->journeys(
            (int) $payload['from'],
            (int) $payload['to'],
            CarbonImmutable::parse($payload['date']),
        ));
    }

    public function show(int $tripId): JsonResponse {
        $trip = $this->timetable->trip($tripId);
        abort_if($trip === null, 404);

        return new JsonResponse($trip);
    }

    public function directions(int $tripId): JsonResponse {
        $directions = GoogleMapsDirections::getDirectionsForTrip($tripId);

        if ($directions === null) {
            return new JsonResponse(['error' => 'Directions are not available for this trip'], 502);
        }

        return new JsonResponse($directions->response);
    }
}
