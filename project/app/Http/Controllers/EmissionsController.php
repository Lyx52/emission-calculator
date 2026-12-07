<?php

namespace App\Http\Controllers;

use App\Services\EmissionsCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmissionsController extends Controller
{
    public function __invoke(Request $request, EmissionsCalculator $calculator): JsonResponse {
        $payload = $request->validate([
            'distance' => 'required|numeric|gt:0|max:5000',
            'passengers' => 'required|integer|min:1|max:200',
        ]);

        return new JsonResponse([
            'version' => config('emissions.version'),
            'results' => $calculator->calculate((float) $payload['distance'], (int) $payload['passengers']),
        ]);
    }
}
