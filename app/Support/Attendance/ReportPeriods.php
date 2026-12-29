<?php

namespace App\Support\Attendance;

use App\Models\Company;
use App\Support\PayPeriods;

/**
 * The cut-off periods offered on the attendance reports.
 */
final class ReportPeriods
{
    private const int LISTED = 6;

    /**
     * Get the current cut-off and the ones before it, newest first. Empty
     * without a payroll schedule.
     *
     * @return list<array{start: string, end: string}>
     */
    public static function recent(Company $company): array
    {
        $schedule = $company->payrollSchedule;

        if ($schedule === null) {
            return [];
        }

        $today = PayPeriods::today();
        // Eight months hold six monthly periods; at most 40 weekly ones.
        $periods = array_filter(
            (new PayPeriods($schedule))->upcoming($today->subMonths(8), 40),
            fn (array $period) => $period['start'] <= $today->toDateString(),
        );

        return array_map(
            fn (array $period) => ['start' => $period['start'], 'end' => $period['end']],
            array_slice(array_reverse($periods), 0, self::LISTED),
        );
    }

    /**
     * Get the current cut-off, or this month without a payroll schedule.
     *
     * @return array{start: string, end: string}
     */
    public static function current(Company $company): array
    {
        $today = PayPeriods::today();

        return self::recent($company)[0] ?? [
            'start' => $today->startOfMonth()->toDateString(),
            'end' => $today->endOfMonth()->toDateString(),
        ];
    }
}
