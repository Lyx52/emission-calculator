<?php

namespace App\Services;

/**
 * Well-to-wheel greenhouse gas emissions of one bus over a distance, following
 * formulas (1)-(11) of the methodology referenced in config/emissions.php.
 */
class EmissionsCalculator
{
    /** The values of a scenario that a visitor may replace with their own */
    public const EDITABLE = ['per_km', 'biogenic_fraction', 'ttw_fossil', 'wtt_fossil', 'wtt_biogenic'];

    /**
     * @param array<string, array<string, float|string>> $overrides values replacing the defaults, per scenario id
     * @return list<array<string, float|string|null>> one unrounded result per scenario; the
     *         emissions are null for a scenario whose consumption is unknown
     */
    public function calculate(float $distanceKm, int $passengers, array $overrides = []): array
    {
        $scenarios = config('emissions.scenarios');
        foreach ($scenarios as $id => $scenario) {
            $scenarios[$id] = array_merge($scenario, array_map(floatval(...), $overrides[$id] ?? []));
        }

        $baseline = $this->emissions($scenarios[config('emissions.baseline')], $distanceKm)['wtw_kg'];

        $results = [];
        foreach ($scenarios as $id => $scenario) {
            $emissions = $this->emissions($scenario, $distanceKm);
            $wtw = $emissions['wtw_kg'];
            $known = $wtw !== null;

            $results[] = [
                'id' => $id,
                'name' => $scenario['name'],
                'unit' => $scenario['unit'],
                ...$emissions,
                // Reported beside the per passenger-km figure, which depends on the load
                'per_km_kg' => $known ? $wtw / $distanceKm : null,
                'per_passenger_kg' => $known ? $wtw / $passengers : null,                    // (9)
                'per_passenger_km_kg' => $known ? $wtw / ($passengers * $distanceKm) : null, // (10)
                // Nothing to compare with if the baseline is unknown or edited down to zero
                'change_percent' => $known && $baseline > 0 ? ($wtw - $baseline) / $baseline * 100 : null,
            ];
        }

        return $results;
    }

    /**
     * @return array{energy: ?float, ttw_kg: ?float, wtt_kg: ?float, wtw_kg: ?float}
     */
    private function emissions(array $scenario, float $distanceKm): array
    {
        if ($scenario['per_km'] === null) {
            return ['energy' => null, 'ttw_kg' => null, 'wtt_kg' => null, 'wtw_kg' => null];
        }

        $biogenic = $scenario['biogenic_fraction'];
        $energy = $distanceKm * $scenario['per_km'];                        // (1), (2)
        // Only the fossil share counts at the exhaust
        $ttw = $energy * (1 - $biogenic) * $scenario['ttw_fossil'];         // (3) + (4)
        $wtt = $energy * ((1 - $biogenic) * $scenario['wtt_fossil']
                + $biogenic * $scenario['wtt_biogenic']);                   // (5) + (6)

        return ['energy' => $energy, 'ttw_kg' => $ttw, 'wtt_kg' => $wtt, 'wtw_kg' => $ttw + $wtt]; // (7), (8)
    }
}
