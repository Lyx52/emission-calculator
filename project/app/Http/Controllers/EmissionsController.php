<?php

namespace App\Http\Controllers;

use App\Services\EmissionsCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmissionsController extends Controller
{
    /** The default factors, for the visitor to view and edit */
    public function factors(): JsonResponse {
        $scenarios = [];
        foreach (config('emissions.scenarios') as $id => $scenario) {
            $scenarios[] = ['id' => $id, ...$scenario];
        }

        return new JsonResponse([
            'version' => config('emissions.version'),
            'scenarios' => $scenarios,
        ]);
    }

    public function calculate(Request $request, EmissionsCalculator $calculator): JsonResponse {
        $ids = implode(',', array_keys(config('emissions.scenarios')));
        $editable = implode(',', EmissionsCalculator::EDITABLE);

        $payload = $request->validate([
            'distance' => 'required|numeric|gt:0|max:5000',
            'passengers' => 'required|integer|min:1|max:200',
            // The visitor's own values; anything left out keeps its default
            'factors' => "sometimes|array:{$ids}",
            'factors.*' => "array:{$editable}",
            'factors.*.per_km' => 'numeric|gt:0|max:100',
            'factors.*.biogenic_fraction' => 'numeric|min:0|max:1',
            'factors.*.ttw_fossil' => 'numeric|min:0|max:100',
            'factors.*.wtt_fossil' => 'numeric|min:0|max:100',
            'factors.*.wtt_biogenic' => 'numeric|min:0|max:100',
        ]);

        return new JsonResponse([
            'version' => config('emissions.version'),
            'results' => $calculator->calculate(
                (float) $payload['distance'],
                (int) $payload['passengers'],
                $payload['factors'] ?? [],
            ),
        ]);
    }
}
