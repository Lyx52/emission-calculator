<?php

/*
 * Emission factors from "Development of a data-supported methodology for creating a digital
 * CO2 emissions calculator..." (Rucins et al., draft of 23.03.2026), Tables 1 and 2.
 *
 * per_km        energy used per kilometre, in `unit`
 * ttw_/wtt_*    kg CO2e per unit of energy, tank-to-wheel and well-to-tank
 */
return [
    'version' => 'article-2026-03-23',

    // Changes are reported relative to this scenario
    'baseline' => 'R1',

    'scenarios' => [
        'R1' => [
            'name' => 'Dīzelis',
            'unit' => 'l',
            'per_km' => 0.28, // 28 l/100 km
            'biogenic_fraction' => 0.0,
            'ttw_fossil' => 2.68,
            'ttw_biogenic' => 0.0,
            'wtt_fossil' => 0.52,
            'wtt_biogenic' => 0.0,
        ],
        'R2' => [
            'name' => 'Elektroautobuss',
            'unit' => 'kWh',
            'per_km' => 1.3,
            'biogenic_fraction' => 0.0,
            'ttw_fossil' => 0.0,
            'ttw_biogenic' => 0.0,
            // Not stated in the article: derived from its Table 3 result (34.3 kg / 286 kWh)
            'wtt_fossil' => 0.12,
            'wtt_biogenic' => 0.0,
        ],
        'R3' => [
            'name' => 'Dīzelis B7',
            'unit' => 'l',
            'per_km' => 0.28,
            'biogenic_fraction' => 0.07,
            'ttw_fossil' => 2.68,
            'ttw_biogenic' => 0.0,
            'wtt_fossil' => 0.52,
            'wtt_biogenic' => 0.5,
        ],
        'R4' => [
            'name' => 'HVO100',
            'unit' => 'l',
            'per_km' => 0.28,
            'biogenic_fraction' => 1.0,
            'ttw_fossil' => 2.68,
            'ttw_biogenic' => 0.0,
            'wtt_fossil' => 0.52,
            // Table 2 value; the article's text also quotes Neste's 0.255
            'wtt_biogenic' => 0.2,
        ],
    ],
];
