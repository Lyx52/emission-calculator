<?php

namespace Tests\Feature;

use App\Services\EmissionsCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmissionsTest extends TestCase
{
    /** The two factors the article used that the spreadsheet has since replaced */
    private const ARTICLE_FACTORS = ['R2' => ['wtt_fossil' => 0.12], 'R4' => ['wtt_biogenic' => 0.2]];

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
    public function test_the_article_factors_reproduce_the_article(int $passengers, array $expected): void
    {
        $results = collect(app(EmissionsCalculator::class)->calculate(220, $passengers, self::ARTICLE_FACTORS))
            ->keyBy('id');

        foreach ($expected as $id => [$total, $perPassenger, $perPassengerKm]) {
            $this->assertSame($total, round($results[$id]['wtw_kg'], 1), "{$id} total");
            $this->assertSame($perPassenger, round($results[$id]['per_passenger_kg'], 1), "{$id} per passenger");
            $this->assertSame($perPassengerKm, round($results[$id]['per_passenger_km_kg'], 3), "{$id} per pax-km");
        }
    }

    public function test_default_factors_match_the_spreadsheet(): void
    {
        // Consumption of one unit per km turns the results into the factors themselves
        $unit = array_fill_keys(array_keys(config('emissions.scenarios')), ['per_km' => 1]);
        $results = collect(app(EmissionsCalculator::class)->calculate(1, 1, $unit))->keyBy('id');

        // Columns "EF_WTW (2)" and "TTW uzskaitāmā"
        $spreadsheet = [
            'R1' => [3.200, 2.680], 'R2' => [0.159, 0], 'R3' => [3.011, 2.492], 'R3a' => [3.059, 2.546],
            'R4' => [0.381, 0], 'R5' => [2.902, 2.356], 'R6' => [1.860, 1.662],
        ];
        $this->assertSame([...array_keys($spreadsheet), 'R7'], $results->keys()->all());
        foreach ($spreadsheet as $id => [$wtw, $ttw]) {
            // The spreadsheet rounds to three places, from unrounded inputs in the case of LPG
            $this->assertEqualsWithDelta($wtw, $results[$id]['wtw_kg'], 0.0011, "{$id} WTW");
            $this->assertEqualsWithDelta($ttw, $results[$id]['ttw_kg'], 0.0006, "{$id} TTW");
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
        $this->assertEqualsWithDelta(-88.09375, $results['R4']['change_percent'], 0.001);
        $this->assertEqualsWithDelta(0, $results['R2']['ttw_kg'], 0.001);
    }

    public function test_natural_gas_factors_follow_the_jec_figures(): void
    {
        $unit = ['R7' => ['per_km' => 1]];
        $result = collect(app(EmissionsCalculator::class)->calculate(1, 1, $unit))->keyBy('id')['R7'];

        // 56.1 and 15.1 g/MJ at 46.6 MJ/kg
        $this->assertEqualsWithDelta(56.1 * 46.6 / 1000, $result['ttw_kg'], 0.0006);
        $this->assertEqualsWithDelta(15.1 * 46.6 / 1000, $result['wtt_kg'], 0.0006);
    }

    public function test_estimated_consumption_is_scaled_from_diesel(): void
    {
        $scenarios = config('emissions.scenarios');
        $diesel = $scenarios['R1']['per_km'];

        $this->assertEqualsWithDelta($diesel * 54 / 42, $scenarios['R5']['per_km'], 0.0001);
        $this->assertEqualsWithDelta($diesel * 67 / 42, $scenarios['R6']['per_km'], 0.0001);
        // 40 % more energy than diesel at 35.86 MJ/l, as natural gas at 46.6 MJ/kg
        $this->assertEqualsWithDelta($diesel * 35.86 * 1.4 / 46.6, $scenarios['R7']['per_km'], 0.0005);
    }

    public function test_scenarios_without_a_consumption_figure_give_no_result_until_one_is_entered(): void
    {
        config()->set('emissions.scenarios.R5.per_km', null);
        config()->set('emissions.scenarios.R6.per_km', null);

        $results = collect($this->getJson('/api/emissions?distance=100&passengers=10')->json('results'))->keyBy('id');
        foreach (['R5', 'R6'] as $id) {
            $this->assertNull($results[$id]['energy']);
            $this->assertNull($results[$id]['wtw_kg']);
            $this->assertNull($results[$id]['change_percent']);
        }

        $results = collect($this->getJson('/api/emissions?distance=100&passengers=10&factors[R5][per_km]=0.4')
            ->assertOk()->json('results'))->keyBy('id');
        $this->assertEqualsWithDelta(116.08, $results['R5']['wtw_kg'], 0.001); // 40 l at 2.902
        $this->assertNull($results['R6']['wtw_kg']);
    }

    public function test_changed_factors_apply_to_that_request_only(): void
    {
        $url = '/api/emissions?distance=100&passengers=10';
        $changed = collect($this->getJson($url.'&factors[R1][ttw_fossil]=3&factors[R2][wtt_fossil]=0')
            ->assertOk()->json('results'))->keyBy('id');

        $this->assertEqualsWithDelta(84, $changed['R1']['ttw_kg'], 0.001);
        $this->assertEqualsWithDelta(14.56, $changed['R1']['wtt_kg'], 0.001); // left at its default
        $this->assertEqualsWithDelta(0, $changed['R2']['wtw_kg'], 0.001);

        $default = collect($this->getJson($url)->json('results'))->keyBy('id');
        $this->assertEqualsWithDelta(75.04, $default['R1']['ttw_kg'], 0.001);
        $this->assertEqualsWithDelta(0.159, $this->getJson('/api/emissions/factors')->json('scenarios.1.wtt_fossil'), 0.0001);
    }

    public function test_a_baseline_edited_to_zero_leaves_nothing_to_compare_with(): void
    {
        $results = $this->getJson('/api/emissions?distance=100&passengers=10&factors[R1][ttw_fossil]=0&factors[R1][wtt_fossil]=0')
            ->assertOk()->json('results');

        $this->assertSame([null], array_values(array_unique(array_column($results, 'change_percent'), SORT_REGULAR)));
    }

    public function test_rejects_impossible_input(): void
    {
        $this->getJson('/api/emissions?distance=0&passengers=10')->assertBadRequest();
        $this->getJson('/api/emissions?distance=10&passengers=0')->assertBadRequest();
        $this->getJson('/api/emissions?passengers=10')->assertBadRequest();
    }

    public static function impossibleFactors(): array
    {
        return [
            'unknown scenario' => ['factors[R9][per_km]=1'],
            'unknown field' => ['factors[R1][name]=x'],
            'not a list' => ['factors=1'],
            'scenario not a list' => ['factors[R1]=1'],
            'more than all biogenic' => ['factors[R3][biogenic_fraction]=1.5'],
            'negative factor' => ['factors[R1][ttw_fossil]=-1'],
            'no consumption' => ['factors[R1][per_km]=0'],
            'not a number' => ['factors[R1][wtt_fossil]=abc'],
        ];
    }

    #[DataProvider('impossibleFactors')]
    public function test_rejects_impossible_factors(string $query): void
    {
        $this->getJson("/api/emissions?distance=10&passengers=10&{$query}")->assertBadRequest();
    }
}
