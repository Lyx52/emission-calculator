<?php

/*
 * Default emission factors from the "Emisiju faktori" spreadsheet (WTW, ISO 14083, scenarios
 * R1-R6) of 08.12.2026. R7 (natural gas) is not in the spreadsheet; see its comment.
 * Visitors can override any value per request; these stay the defaults.
 *
 * Consumption is not in the spreadsheet. Diesel (28 l/100 km, also assumed for its blends and
 * HVO) and electricity come from the article (Rucins et al., draft of 23.03.2026). The other
 * fuels are estimates scaled from that diesel figure, so every row describes a comparable bus.
 *
 * per_km        energy used per kilometre, in `unit`; null if unknown
 * ttw_/wtt_*    kg CO2e per unit of energy, tank-to-wheel and well-to-tank
 *
 * Tank-to-wheel CO2 of the biogenic share is not counted, so there is no ttw_biogenic.
 */
$diesel = ['unit' => 'l', 'per_km' => 0.28, 'ttw_fossil' => 2.68, 'wtt_fossil' => 0.52];

return [
    'version' => 'factors-xlsx-2026-12-08',

    // Changes are reported relative to this scenario
    'baseline' => 'R1',

    'scenarios' => [
        'R1' => [
            'label' => 'R1',
            'name' => 'Dīzelis (B0)',
            ...$diesel,
            'biogenic_fraction' => 0.0,
            'wtt_biogenic' => 0.0,
        ],
        'R2' => [
            'label' => 'R2',
            'name' => 'Elektroautobuss',
            'unit' => 'kWh',
            'per_km' => 1.3,
            'biogenic_fraction' => 0.0,
            'ttw_fossil' => 0.0,
            // Average intensity of electricity generated in Latvia in 2025
            'wtt_fossil' => 0.159,
            'wtt_biogenic' => 0.0,
        ],
        'R3' => [
            'label' => 'R3',
            'name' => 'Dīzelis B7',
            ...$diesel,
            'biogenic_fraction' => 0.07,
            'wtt_biogenic' => 0.5,
        ],
        'R3a' => [
            'label' => 'R3 variants',
            'name' => 'Dīzelis + 5 % HVO',
            ...$diesel,
            'biogenic_fraction' => 0.05,
            'wtt_biogenic' => 0.381,
        ],
        'R4' => [
            'label' => 'R4',
            'name' => 'HVO100',
            // The fossil factors are blank in the spreadsheet. They have no effect at a biogenic
            // fraction of 1, and make a lower fraction behave as a blend with diesel.
            ...$diesel,
            'biogenic_fraction' => 1.0,
            'wtt_biogenic' => 0.381,
        ],
        'R5' => [
            'label' => 'R5',
            'name' => 'Benzīns (E0)',
            'unit' => 'l',
            // 28 x 54/42: petrol against diesel for the same bus (LiAZ-677) in the norms of
            // the Russian Ministry of Transport, AM-23-r
            'per_km' => 0.36,
            'biogenic_fraction' => 0.0,
            'ttw_fossil' => 2.356,
            'wtt_fossil' => 0.546,
            'wtt_biogenic' => 0.0,
        ],
        'R6' => [
            'label' => 'R6',
            'name' => 'LPG',
            'unit' => 'l',
            // 28 x 67/42: LPG against diesel for the same bus, source as for R5. Other LPG bus
            // reports run higher, up to about 56 l/100 km
            'per_km' => 0.4467,
            'biogenic_fraction' => 0.0,
            'ttw_fossil' => 1.662,
            'wtt_fossil' => 0.197,
            'wtt_biogenic' => 0.0,
        ],
        // The gas that Latvian buses actually run on. Factors from JEC WTW v5, worked out the way
        // the spreadsheet does for LPG: g CO2e/MJ x 46.6 MJ/kg (Table 9, CNG EU mix)
        'R7' => [
            'label' => 'R7',
            'name' => 'Dabasgāze (CNG)',
            'unit' => 'kg',
            // 28 l x 35.86 MJ/l x 1.4 / 46.6 MJ/kg. Euro VI CNG buses used 33-50 % more energy
            // than diesel ones in the UK Low Emission Bus Scheme monitoring
            'per_km' => 0.302,
            'biogenic_fraction' => 0.0,
            // 56.1 g/MJ. The table's own kg/kg column, worked out from carbon content, says 2.60
            'ttw_fossil' => 2.614,
            // 15.1 g/MJ, gas piped 4000 km (Table A1.1, GPCG1b). Supply as LNG (GRCG1, 17.4 g/MJ)
            // would give 0.811
            'wtt_fossil' => 0.704,
            'wtt_biogenic' => 0.0,
        ],
    ],
];
