<?php

namespace App\Services;

/**
 * Well-to-wheel greenhouse gas emissions of one bus over a distance, following
 * formulas (1)-(11) of the methodology referenced in config/emissions.php.
 */
class EmissionsCalculator
{
    /**
     * @return list<array<string, float|string>> one unrounded result per scenario
     */
    public function calculate(float $distanceKm, int $passengers): array
    {
        $scenarios = config('emissions.scenarios');
        $baseline = $this->wtw($scenarios[config('emissions.baseline')], $distanceKm);

        $results = [];
        foreach ($scenarios as $id => $scenario) {
            $energy = $distanceKm * $scenario['per_km'];                    // (1), (2)
            $ttw = $energy * $this->factor($scenario, 'ttw');               // (3) + (4)
            $wtt = $energy * $this->factor($scenario, 'wtt');               // (5) + (6)
            $wtw = $ttw + $wtt;                                             // (7), (8)

            $results[] = [
                'id' => $id,
                'name' => $scenario['name'],
                'energy' => $energy,
                'unit' => $scenario['unit'],
                'ttw_kg' => $ttw,
                'wtt_kg' => $wtt,
                'wtw_kg' => $wtw,
                // Reported beside the per passenger-km figure, which depends on the load
                'per_km_kg' => $wtw / $distanceKm,
                'per_passenger_kg' => $wtw / $passengers,                    // (9)
                'per_passenger_km_kg' => $wtw / ($passengers * $distanceKm), // (10)
                'change_percent' => ($wtw - $baseline) / $baseline * 100,
            ];
        }

        return $results;
    }

    private function wtw(array $scenario, float $distanceKm): float
    {
        return $distanceKm * $scenario['per_km']
            * ($this->factor($scenario, 'ttw') + $this->factor($scenario, 'wtt'));
    }

    /** Emission factor weighted by the fossil and biogenic shares of the fuel */
    private function factor(array $scenario, string $stage): float
    {
        $biogenic = $scenario['biogenic_fraction'];

        return (1 - $biogenic) * $scenario["{$stage}_fossil"] + $biogenic * $scenario["{$stage}_biogenic"];
    }
}
