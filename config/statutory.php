<?php

/*
|--------------------------------------------------------------------------
| Philippine pay rules
|--------------------------------------------------------------------------
|
| Every table starts on a date. A payroll uses the latest table that started
| on or before the end of its cut-off. When a rate changes, add a table and
| leave the old one, so that earlier periods can still be worked out.
|
| Amounts and rates are strings, never floats. Checked December 2026.
|
*/

return [

    /*
    | SSS Circular 2024-006 (19 December 2024), under RA 11199. The credit is
    | the pay rounded to the nearest step. Up to regular_limit goes to regular
    | SSS and the rest to the Mandatory Provident Fund (MPF). Employees'
    | Compensation (EC) is paid by the employer alone.
    */
    'sss' => [
        [
            'from' => '2025-01-01',
            'employee' => '0.05',
            'employer' => '0.10',
            'min_credit' => '5000',
            'max_credit' => '35000',
            'step' => '500',
            'regular_limit' => '20000',
            'ec_low' => '10.00',
            'ec_high' => '30.00',
            'ec_high_from' => '15000',
        ],
    ],

    /*
    | PhilHealth advisories PA2025-0002 and PA2026-0042, under RA 11223. The
    | premium is 5% of basic pay, half each.
    */
    'philhealth' => [
        ['from' => '2024-01-01', 'share' => '0.025', 'floor' => '10000', 'ceiling' => '100000'],
    ],

    /*
    | Pag-IBIG Circular 460, from February 2024.
    */
    'pagibig' => [
        [
            'from' => '2024-02-01',
            'ceiling' => '10000',
            'low_pay' => '1500',
            'employee_low' => '0.01',
            'employee' => '0.02',
            'employer' => '0.02',
        ],
    ],

    /*
    | BIR RR 11-2018, Annex E, from January 2023. Tax is the base plus the rate
    | on what exceeds the first amount.
    */
    'withholding_tax' => [
        [
            'from' => '2023-01-01',
            'weekly' => [
                ['153846', '42355.65', '0.35'],
                ['38462', '7740.45', '0.30'],
                ['15385', '1971.20', '0.25'],
                ['7692', '432.60', '0.20'],
                ['4808', '0', '0.15'],
            ],
            'semi_monthly' => [
                ['333333', '91770.70', '0.35'],
                ['83333', '16770.70', '0.30'],
                ['33333', '4270.70', '0.25'],
                ['16667', '937.50', '0.20'],
                ['10417', '0', '0.15'],
            ],
            'monthly' => [
                ['666667', '183541.80', '0.35'],
                ['166667', '33541.80', '0.30'],
                ['66667', '8541.80', '0.25'],
                ['33333', '1875', '0.20'],
                ['20833', '0', '0.15'],
            ],
        ],
    ],

    /*
    | Tax-free 13th month pay and other benefits in a year: Tax Code section
    | 32(B)(7)(e), as amended by RA 10963 (TRAIN).
    */
    'benefits_limit' => [
        ['from' => '2018-01-01', 'amount' => '90000.00'],
    ],

    /*
    | DOLE-BWC, Handbook on Workers' Statutory Monetary Benefits, 2024 edition,
    | chapters 2 to 5. Rates are for the first eight hours, including the
    | basic 100%. Keys: holidays on the day, then whether it is a rest day.
    | "double_special" is two special non-working days on one date.
    */
    'premiums' => [
        [
            'from' => '2018-01-01',
            'worked' => [
                'ordinary' => ['1.00', '1.30'],
                'special' => ['1.30', '1.50'],
                'double_special' => ['1.50', '1.95'],
                'regular' => ['2.00', '2.60'],
                'double_regular' => ['3.00', '3.90'],
            ],
            // Paid on a regular holiday even without work.
            'unworked' => ['regular' => '1.00', 'double_regular' => '2.00'],
            // On top of the rate of the day.
            'overtime' => '1.25',
            'overtime_day_off' => '1.30',
            'night' => '0.10',
            // 10 PM to 6 AM, in minutes from midnight.
            'night_starts' => 1320,
            'night_ends' => 360,
        ],
    ],

];
