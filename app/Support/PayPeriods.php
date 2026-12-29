<?php

namespace App\Support;

use App\Enums\HolidayType;
use App\Enums\PayFrequency;
use App\Models\Company;
use App\Models\PayrollSchedule;
use Carbon\CarbonImmutable;

/**
 * Works out cut-off periods and paydays from a payroll schedule.
 *
 * Periods always follow each other without gaps: each one starts the day after
 * the previous cut-off. Days 29 to 31 fall back to the last day of a shorter
 * month.
 */
final class PayPeriods
{
    public const string TIMEZONE = 'Asia/Manila';

    /**
     * @param  array<string, string>  $closedDays  Holiday names keyed by date (Y-m-d)
     */
    public function __construct(
        private readonly PayrollSchedule $schedule,
        private readonly array $closedDays = [],
    ) {}

    /**
     * Use the company's own non-working holidays when moving paydays.
     */
    public static function for(Company $company, PayrollSchedule $schedule): self
    {
        $today = self::today();

        /** @var array<string, string> $closedDays */
        $closedDays = $company->holidays()
            ->where('type', '!=', HolidayType::SpecialWorking)
            ->whereBetween('date', [
                $today->subMonths(2)->toDateString(),
                $today->addYear()->toDateString(),
            ])
            ->pluck('name', 'date')
            ->all();

        return new self($schedule, $closedDays);
    }

    /**
     * Get today's date on the Philippine calendar.
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(self::TIMEZONE)->toDateString());
    }

    /**
     * Get the next periods to be paid, starting with the first payday on or
     * after the given date.
     *
     * @return list<array{start: string, end: string, payday: string, usualPayday: string, movedFor: string|null}>
     */
    public function upcoming(CarbonImmutable $from, int $count): array
    {
        $periods = [];
        $previousEnd = null;

        foreach ($this->cutoffs($from) as [$end, $usualPayday]) {
            if ($previousEnd !== null) {
                [$payday, $movedFor] = $this->workingPayday($usualPayday);

                if ($payday->gte($from)) {
                    $periods[] = [
                        'start' => $previousEnd->addDay()->toDateString(),
                        'end' => $end->toDateString(),
                        'payday' => $payday->toDateString(),
                        'usualPayday' => $usualPayday->toDateString(),
                        'movedFor' => $movedFor,
                    ];
                }

                if (count($periods) === $count) {
                    break;
                }
            }

            $previousEnd = $end;
        }

        return $periods;
    }

    /**
     * Get cut-off dates with their usual paydays, in order, from about two
     * months before the given date.
     *
     * @return iterable<array{CarbonImmutable, CarbonImmutable}>
     */
    private function cutoffs(CarbonImmutable $from): iterable
    {
        return $this->schedule->frequency === PayFrequency::Weekly
            ? $this->weeklyCutoffs($from)
            : $this->monthlyCutoffs($from);
    }

    /**
     * @return iterable<array{CarbonImmutable, CarbonImmutable}>
     */
    private function weeklyCutoffs(CarbonImmutable $from): iterable
    {
        $cutoff = (int) $this->schedule->cutoff_weekday;
        $daysToPayday = ((int) $this->schedule->pay_weekday - $cutoff + 7) % 7;
        $end = $from->startOfWeek(CarbonImmutable::MONDAY)->subWeeks(4)->addDays($cutoff - 1);

        while (true) {
            yield [$end, $end->addDays($daysToPayday)];

            $end = $end->addWeek();
        }
    }

    /**
     * @return iterable<array{CarbonImmutable, CarbonImmutable}>
     */
    private function monthlyCutoffs(CarbonImmutable $from): iterable
    {
        $rules = [[(int) $this->schedule->first_cutoff_day, (int) $this->schedule->first_pay_day]];

        if ($this->schedule->frequency === PayFrequency::SemiMonthly) {
            $rules[] = [(int) $this->schedule->second_cutoff_day, (int) $this->schedule->second_pay_day];
        }

        $month = $from->startOfMonth()->subMonths(3);

        while (true) {
            foreach ($rules as [$cutoffDay, $payDay]) {
                // Compare the chosen days, not the actual dates, so that a short
                // February does not pull a payday into the wrong month.
                $payMonth = $payDay >= $cutoffDay ? $month : $month->addMonth();

                yield [self::dayOf($month, $cutoffDay), self::dayOf($payMonth, $payDay)];
            }

            $month = $month->addMonth();
        }
    }

    /**
     * Move a payday to the previous working day when it falls on a weekend or
     * a non-working holiday.
     *
     * @return array{CarbonImmutable, string|null} The payday and why it moved
     */
    private function workingPayday(CarbonImmutable $payday): array
    {
        if (! $this->schedule->move_payday_earlier) {
            return [$payday, null];
        }

        $reason = $this->closedReason($payday);

        while ($this->closedReason($payday) !== null) {
            $payday = $payday->subDay();
        }

        return [$payday, $reason];
    }

    private function closedReason(CarbonImmutable $date): ?string
    {
        return $this->closedDays[$date->toDateString()]
            ?? ($date->isWeekend() ? $date->format('l') : null);
    }

    private static function dayOf(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->setDay(min($day, $month->daysInMonth));
    }
}
