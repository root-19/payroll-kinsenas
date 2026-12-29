<?php

namespace App\Support\Reports;

use App\Models\Company;
use App\Support\Attendance\ReportPeriods;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;

/**
 * The periods offered above a report.
 */
final class PeriodChoices
{
    /**
     * @return non-empty-list<array{start: string, end: string, label: string}> The first one is the default
     */
    public static function ranges(Company $company): array
    {
        $today = PayPeriods::today();
        $lastMonth = $today->startOfMonth()->subMonth();
        $lastYear = $today->startOfYear()->subYear();
        $cutoff = ReportPeriods::recent($company)[0] ?? null;

        $choices = [
            self::choice($today->startOfYear(), $today->endOfYear(), 'This year, '.$today->year),
            self::choice($today->startOfMonth(), $today->endOfMonth(), 'This month, '.$today->format('F Y')),
            ...($cutoff === null ? [] : [self::choice(CarbonImmutable::parse($cutoff['start']), CarbonImmutable::parse($cutoff['end']), 'Current cut-off')]),
            self::choice($lastMonth, $lastMonth->endOfMonth(), 'Last month, '.$lastMonth->format('F Y')),
            self::choice($lastYear, $lastYear->endOfYear(), 'Last year, '.$lastYear->year),
        ];

        // A monthly cut-off can be the same as this month.
        $first = array_shift($choices);
        $seen = [$first['start'].$first['end'] => true];
        $periods = [$first];

        foreach ($choices as $choice) {
            $dates = $choice['start'].$choice['end'];

            if (! isset($seen[$dates])) {
                $seen[$dates] = true;
                $periods[] = $choice;
            }
        }

        return $periods;
    }

    /**
     * Offer this year and every year that has leave balances, newest first.
     *
     * @return non-empty-list<array{start: string, end: string, label: string}>
     */
    public static function years(Company $company): array
    {
        $years = array_unique([PayPeriods::today()->year, ...array_values($company->leaveBalances()->distinct()->pluck('year')->all())]);
        rsort($years);

        return array_map(function (int $year): array {
            $start = CarbonImmutable::create($year, 1, 1) ?? PayPeriods::today()->startOfYear();

            return self::choice($start, $start->endOfYear(), (string) $year);
        }, $years);
    }

    /**
     * Offer this month and the ones before it, newest first.
     *
     * @return non-empty-list<array{start: string, end: string, label: string}>
     */
    public static function months(): array
    {
        $month = PayPeriods::today()->startOfMonth();

        return array_map(function (int $ago) use ($month): array {
            $start = $month->subMonths($ago);

            return self::choice($start, $start->endOfMonth(), $start->format('F Y'));
        }, range(0, 23));
    }

    /**
     * @return array{start: string, end: string, label: string}
     */
    private static function choice(CarbonImmutable $start, CarbonImmutable $end, string $label): array
    {
        return ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'label' => $label];
    }
}
