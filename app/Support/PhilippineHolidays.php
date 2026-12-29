<?php

namespace App\Support;

use App\Enums\HolidayType;
use App\Support\Presets\Preset;

/**
 * National holidays, only for years the President has already proclaimed.
 *
 * Dates were read from the proclamation texts in December 2026:
 * - 2026: Proclamation No. 1006 (3 September 2025)
 *   https://lawphil.net/executive/proc/proc2025/proc_1006_2025.html
 * - 2026 Eid'l Fitr: Proclamation No. 1189 (12 March 2026)
 *   https://lawphil.net/executive/proc/proc2026/proc_1189_2026.html
 * - 2026 Eid'l Adha: Proclamation No. 1264 (21 May 2026)
 *   https://lawphil.net/executive/proc/proc2026/proc_1264_2026.html
 * - 2027: Proclamation No. 1427 (8 September 2026)
 *   https://lawphil.net/executive/proc/proc2026/proc_1427_2026.html
 *
 * The legal basis for the yearly list is RA 9492, RA 9177 (Eid'l Fitr), RA 9849
 * (Eid'l Adha), RA 9256 (Ninoy Aquino Day) and RA 10966 (8 December).
 *
 * The 2027 Eid dates are not proclaimed yet, so they are left out and listed
 * under "missing". Never add a date here from a prediction.
 */
final class PhilippineHolidays
{
    private const array YEARS = [
        2026 => [
            'source' => 'Proclamations 1006, 1189 and 1264',
            'missing' => [],
            'dates' => [
                ['new-year', '01-01', "New Year's Day", HolidayType::Regular],
                ['chinese-new-year', '02-17', 'Chinese New Year', HolidayType::SpecialNonWorking],
                ['edsa', '02-25', 'EDSA People Power Revolution Anniversary', HolidayType::SpecialWorking],
                ['eid-fitr', '03-20', "Eid'l Fitr", HolidayType::Regular],
                ['maundy-thursday', '04-02', 'Maundy Thursday', HolidayType::Regular],
                ['good-friday', '04-03', 'Good Friday', HolidayType::Regular],
                ['black-saturday', '04-04', 'Black Saturday', HolidayType::SpecialNonWorking],
                ['kagitingan', '04-09', 'Araw ng Kagitingan', HolidayType::Regular],
                ['labor-day', '05-01', 'Labor Day', HolidayType::Regular],
                ['eid-adha', '05-27', "Eid'l Adha", HolidayType::Regular],
                ['independence-day', '06-12', 'Independence Day', HolidayType::Regular],
                ['ninoy-aquino', '08-21', 'Ninoy Aquino Day', HolidayType::SpecialNonWorking],
                ['national-heroes', '08-31', 'National Heroes Day', HolidayType::Regular],
                ['all-saints', '11-01', "All Saints' Day", HolidayType::SpecialNonWorking],
                ['all-souls', '11-02', "All Souls' Day", HolidayType::SpecialNonWorking],
                ['bonifacio', '11-30', 'Bonifacio Day', HolidayType::Regular],
                ['immaculate-conception', '12-08', 'Feast of the Immaculate Conception of Mary', HolidayType::SpecialNonWorking],
                ['christmas-eve', '12-24', 'Christmas Eve', HolidayType::SpecialNonWorking],
                ['christmas', '12-25', 'Christmas Day', HolidayType::Regular],
                ['rizal-day', '12-30', 'Rizal Day', HolidayType::Regular],
                ['last-day', '12-31', 'Last Day of the Year', HolidayType::SpecialNonWorking],
            ],
        ],
        2027 => [
            'source' => 'Proclamation 1427',
            'missing' => ["Eid'l Fitr", "Eid'l Adha"],
            'dates' => [
                ['new-year', '01-01', "New Year's Day", HolidayType::Regular],
                // Chinese New Year, Black Saturday, All Souls' Day and Christmas
                // Eve: the recitals declare them special (non-working) days, as in
                // earlier years. The online copy prints them under the "working"
                // heading, where its fourth heading seems to have been dropped.
                ['chinese-new-year', '02-06', 'Chinese New Year', HolidayType::SpecialNonWorking],
                ['edsa', '02-25', 'EDSA People Power Revolution Anniversary', HolidayType::SpecialWorking],
                ['maundy-thursday', '03-25', 'Maundy Thursday', HolidayType::Regular],
                ['good-friday', '03-26', 'Good Friday', HolidayType::Regular],
                ['black-saturday', '03-27', 'Black Saturday', HolidayType::SpecialNonWorking],
                ['kagitingan', '04-09', 'Araw ng Kagitingan', HolidayType::Regular],
                ['labor-day', '05-01', 'Labor Day', HolidayType::Regular],
                ['independence-day', '06-12', 'Independence Day', HolidayType::Regular],
                ['ninoy-aquino', '08-21', 'Ninoy Aquino Day', HolidayType::SpecialNonWorking],
                ['national-heroes', '08-30', 'National Heroes Day', HolidayType::Regular],
                ['all-saints', '11-01', "All Saints' Day", HolidayType::SpecialNonWorking],
                ['all-souls', '11-02', "All Souls' Day", HolidayType::SpecialNonWorking],
                ['bonifacio', '11-30', 'Bonifacio Day', HolidayType::Regular],
                ['immaculate-conception', '12-08', 'Feast of the Immaculate Conception of Mary', HolidayType::SpecialNonWorking],
                ['christmas-eve', '12-24', 'Christmas Eve', HolidayType::SpecialNonWorking],
                ['christmas', '12-25', 'Christmas Day', HolidayType::Regular],
                ['rizal-day', '12-30', 'Rizal Day', HolidayType::Regular],
                ['last-day', '12-31', 'Last Day of the Year', HolidayType::SpecialNonWorking],
            ],
        ],
    ];

    /**
     * @return list<int>
     */
    public static function years(): array
    {
        return array_keys(self::YEARS);
    }

    /**
     * @return list<array{key: string, date: string, name: string, type: HolidayType}>
     */
    public static function forYear(int $year): array
    {
        $holidays = [];

        foreach (self::YEARS[$year]['dates'] ?? [] as [$key, $monthAndDay, $name, $type]) {
            $holidays[] = [
                'key' => "{$year}-{$key}",
                'date' => "{$year}-{$monthAndDay}",
                'name' => $name,
                'type' => $type,
            ];
        }

        return $holidays;
    }

    /**
     * Get the holidays of a year for review; empty when it is not proclaimed.
     *
     * @return list<Preset>
     */
    public static function presets(int $year): array
    {
        return array_map(fn (array $day) => new Preset($day['key'], [
            'name' => $day['name'],
            'date' => $day['date'],
            'type' => $day['type']->value,
        ]), self::forYear($year));
    }

    /**
     * @return list<Preset>
     */
    public static function allPresets(): array
    {
        return array_merge(...array_map(self::presets(...), self::years()));
    }

    /**
     * Get where the dates of a year come from and which are still missing.
     *
     * @return array{source: string, missing: list<string>}|null
     */
    public static function proclamation(int $year): ?array
    {
        $list = self::YEARS[$year] ?? null;

        return $list === null ? null : ['source' => $list['source'], 'missing' => $list['missing']];
    }
}
