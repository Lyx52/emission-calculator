<?php

namespace Tests\Feature;

use App\Services\EmissionsCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmissionsTest extends TestCase
{
    /**
     * Table 3 of the article: the 220 km Liepāja–Rīga route.
     * Per scenario: total kg, kg per passenger, kg per passenger-km.
     */
    public static function table3(): array
    {
        return [
            '20 passengers' => [20, [
                'R1' => [197.1, 9.9, 0.045], 'R2' => [34.3, 1.7, 0.008],
                'R3' => [185.5, 9.3, 0.042], 'R4' => [12.3, 0.6, 0.003],
            ]],
            '40 passengers' => [40, [
                'R1' => [197.1, 4.9, 0.022], 'R2' => [34.3, 0.9, 0.004],
                'R3' => [185.5, 4.6, 0.021], 'R4' => [12.3, 0.3, 0.001],
            ]],
            '60 passengers' => [60, [
                'R1' => [197.1, 3.3, 0.015], 'R2' => [34.3, 0.6, 0.003],
                'R3' => [185.5, 3.1, 0.014], 'R4' => [12.3, 0.2, 0.001],
            ]],
        ];
    }

    #[DataProvider('table3')]
    public function test_results_reproduce_the_article(int $passengers, array $expected): void
    {
        $results = collect(app(EmissionsCalculator::class)->calculate(220, $passengers))->keyBy('id');

        foreach ($expected as $id => [$total, $perPassenger, $perPassengerKm]) {
            $this->assertSame($total, round($results[$id]['wtw_kg'], 1), "{$id} total");
            $this->assertSame($perPassenger, round($results[$id]['per_passenger_kg'], 1), "{$id} per passenger");
            $this->assertSame($perPassengerKm, round($results[$id]['per_passenger_km_kg'], 3), "{$id} per pax-km");
        }
    }

    public function test_tank_and_supply_emissions_add_up_and_compare_to_diesel(): void
    {
        $response = $this->getJson('/api/emissions?distance=100&passengers=10')->assertOk();
        $results = collect($response->json('results'))->keyBy('id');

        // 28 l of diesel: 75.04 kg from the exhaust, 14.56 kg from fuel supply
        $this->assertEqualsWithDelta(75.04, $results['R1']['ttw_kg'], 0.001);
        $this->assertEqualsWithDelta(14.56, $results['R1']['wtt_kg'], 0.001);
        $this->assertEqualsWithDelta(0.896, $results['R1']['per_km_kg'], 0.001);
        $this->assertEqualsWithDelta(0, $results['R1']['change_percent'], 0.001);
        // HVO and electricity have no fossil exhaust emissions
        $this->assertEqualsWithDelta(0, $results['R4']['ttw_kg'], 0.001);
        $this->assertEqualsWithDelta(-93.75, $results['R4']['change_percent'], 0.001);
        $this->assertEqualsWithDelta(0, $results['R2']['ttw_kg'], 0.001);
    }

    public function test_rejects_impossible_input(): void
    {
        $this->getJson('/api/emissions?distance=0&passengers=10')->assertBadRequest();
        $this->getJson('/api/emissions?distance=10&passengers=0')->assertBadRequest();
        $this->getJson('/api/emissions?passengers=10')->assertBadRequest();
    }
}
