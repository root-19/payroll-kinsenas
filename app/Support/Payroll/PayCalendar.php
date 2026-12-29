<?php

namespace App\Support\Payroll;

use App\Models\Company;
use App\Models\PayrollSchedule;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;

/**
 * The cut-off periods of a company's payroll schedule, with their place in the
 * month. A period belongs to the month in which its cut-off falls.
 *
 * @phpstan-type Period array{start: string, end: string, payday: string, month: string, position: int, periods: int}
 */
final class PayCalendar
{
    /**
     * Get the periods that end between two dates.
     *
     * @return list<Period>
     */
    public static function between(Company $company, PayrollSchedule $schedule, string $from, string $to): array
    {
        $first = CarbonImmutable::parse($from)->startOfMonth();
        $last = CarbonImmutable::parse($to)->endOfMonth()->toDateString();
        /** @var array<string, string> $closedDays */
        $closedDays = $company->holidays()
            ->where('type', '!=', 'special_working')
            ->whereBetween('date', [$first->subMonth()->toDateString(), CarbonImmutable::parse($last)->addMonths(2)->toDateString()])
            ->pluck('name', 'date')->all();
        $byMonth = [];
        // Paydays can come up to a month before or after the cut-off.
        $count = (int) ceil($first->diffInDays(CarbonImmutable::parse($last)) / 7) + 16;

        foreach ((new PayPeriods($schedule, $closedDays))->upcoming($first->subMonth(), $count) as $period) {
            $byMonth[substr($period['end'], 0, 7)][] = $period;
        }

        $periods = [];

        foreach ($byMonth as $month => $list) {
            foreach ($list as $index => $period) {
                if ($period['end'] >= $from && $period['end'] <= $to) {
                    $periods[] = [
                        'start' => $period['start'], 'end' => $period['end'], 'payday' => $period['payday'],
                        'month' => (string) $month, 'position' => $index + 1, 'periods' => count($list),
                    ];
                }
            }
        }

        return $periods;
    }

    /**
     * Get the periods to choose from, newest first: the current one and those
     * of the last months.
     *
     * @return list<Period>
     */
    public static function recent(Company $company): array
    {
        $schedule = $company->payrollSchedule;

        if ($schedule === null) {
            return [];
        }

        $today = PayPeriods::today();
        $periods = self::between(
            $company, $schedule, $today->subMonths(3)->toDateString(), $today->addMonths(2)->toDateString(),
        );

        return array_reverse(array_values(array_filter(
            $periods,
            fn (array $period) => $period['start'] <= $today->toDateString() && $period['start'] >= StatutoryRates::firstDate(),
        )));
    }
}
