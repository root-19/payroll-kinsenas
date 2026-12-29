<?php

namespace App\Support\Payroll;

use App\Enums\AdjustmentKind;
use App\Enums\ContributionTiming;
use App\Enums\PayFrequency;
use App\Enums\PayItemKind;
use App\Enums\SalaryType;
use App\Enums\TaxTreatment;
use App\Support\MonthlyPay;

/**
 * Works out one employee's pay for one period. It reads nothing from the
 * database, so every figure follows from the input.
 *
 * How it counts:
 * - The daily and hourly rates are rounded to the centavo first (PayRates).
 *   Minutes with the same rate are added up, and each line is rounded once.
 * - Monthly pay is the salary of the period less absences, late and undertime
 *   at the daily rate. The salary already holds 100% of the days it covers
 *   (see isCovered), so work on a covered holiday adds only the rest.
 * - Daily pay is one daily rate for each day worked. Hourly pay is the hours
 *   worked. Both add 100% for a regular holiday without work.
 * - A missed minute costs the daily rate divided by the minutes of the shift.
 * - Premiums and their sources are in config/statutory.php.
 */
final class PayCalculator
{
    /**
     * Monthly pay with these days per year leaves out special days (DOLE
     * handbook, chapter 1, notes h and i).
     */
    private const array WITHOUT_SPECIAL_DAYS = ['305', '253'];

    private const array TIME_LINES = [
        'basic', 'regular', 'paid_leave', 'holiday', 'rest_day', 'overtime', 'night_differential',
    ];

    private readonly PayResult $result;

    private readonly StatutoryRates $rules;

    /**
     * Minutes by line and rate, so that each line is rounded once.
     *
     * @var array<string, array{code: string, minutes: int, rate: numeric-string}>
     */
    private array $hours = [];

    private function __construct(private readonly PayInput $input)
    {
        $this->result = new PayResult;
        $this->result->warnings = $input->warnings;
        $this->rules = StatutoryRates::on($input->periodEnd);
    }

    public static function calculate(PayInput $input): PayResult
    {
        $calculator = new self($input);
        $calculator->basicPay();
        $calculator->premiums();
        $calculator->extras();
        $calculator->contributions();
        $calculator->withholdingTax();
        $calculator->otherDeductions();
        $calculator->notes();

        return $calculator->result;
    }

    /**
     * Get a month's salary for one period of the schedule.
     *
     * @param  numeric-string  $monthly
     * @return numeric-string
     */
    public static function periodSalary(string $monthly, PayFrequency $frequency, int $position): string
    {
        return match ($frequency) {
            PayFrequency::Monthly => $monthly,
            PayFrequency::SemiMonthly => MonthlyPay::halves($monthly)[$position <= 1 ? 0 : 1],
            PayFrequency::Weekly => Money::round(Money::divide(Money::times($monthly, '12'), '52')),
        };
    }

    private function basicPay(): void
    {
        $input = $this->input;
        $daily = $input->rates->daily;
        $isMonthly = $input->salaryType === SalaryType::Monthly;
        $worked = $paidLeave = $missed = $covered = '0';
        $minutes = 0;
        /** @var array<int, array{late: int, undertime: int}> $short */
        $short = [];

        foreach ($input->days as $day) {
            $isCovered = $this->isCovered($day);
            $covered = $isCovered ? bcadd($covered, '1', 2) : $covered;

            if ($day->isWorkday()) {
                $paidLeave = bcadd($paidLeave, $day->paidLeave, 2);

                if ($day->state === PayDay::WORKED) {
                    $worked = bcadd($worked, $day->workShare(), 2);
                    $minutes += $day->worked;
                    $short[$day->shift]['late'] = ($short[$day->shift]['late'] ?? 0) + $day->late;
                    $short[$day->shift]['undertime'] = ($short[$day->shift]['undertime'] ?? 0) + $day->undertime;
                } else {
                    $missed = bcadd($missed, $day->workShare(), 2);
                }

                if ($day->state === PayDay::UNRECORDED || $day->assumed) {
                    $this->result->unrecordedDays++;
                }
            }

            // Unpaid leave can also cover rest days that the salary pays for.
            if ($isCovered) {
                $missed = bcadd($missed, $day->unpaidLeave, 2);
            }
        }

        if ($isMonthly) {
            $salary = self::periodSalary($input->rates->monthly, $input->frequency, $input->monthPosition);
            $detail = null;

            if (! $input->wholePeriod) {
                $salary = Money::min(Money::round(Money::times($daily, $covered)), $salary);
                $detail = self::days($covered, 'paid ').' x '.Money::format($daily);
            }

            $this->earn('basic', 'Basic salary', $salary, $detail);

            // Someone who missed every paid day gets no pay for the period.
            $absence = bccomp($missed, $covered, 2) >= 0
                ? $salary
                : Money::min(Money::round(Money::times($daily, $missed)), $salary);
            $this->result->add('deduction', 'absence', 'Absences', $absence, self::days($missed).' x '.Money::format($daily));
        } elseif ($input->salaryType === SalaryType::Daily) {
            $this->earn('regular', 'Regular pay', Money::round(Money::times($daily, $worked)), self::days($worked).' x '.Money::format($daily));
        } else {
            $this->earn('regular', 'Regular pay', $this->payFor($minutes, '1'), self::hours($minutes).' x '.Money::format($input->rates->hourly));
        }

        if (! $isMonthly) {
            $this->earn('paid_leave', 'Paid leave', Money::round(Money::times($daily, $paidLeave)), self::days($paidLeave).' x '.Money::format($daily));
        }

        // Hourly pay already leaves out the minutes that were not worked.
        if ($input->salaryType !== SalaryType::Hourly) {
            foreach (['late' => 'Late', 'undertime' => 'Undertime'] as $key => $label) {
                $amount = '0';

                foreach ($short as $shift => $lost) {
                    $amount = bcadd($amount, Money::divide(Money::times($daily, (string) $lost[$key]), (string) max($shift, 1)), 10);
                }

                $this->result->add('deduction', $key, $label, Money::round($amount), self::hours(array_sum(array_column($short, $key))));
            }
        }

        $this->result->basicEarned = Money::minus(
            $this->result->totalOf(['basic', 'regular', 'paid_leave']),
            $this->result->totalOf(['absence', 'late', 'undertime']),
        );
    }

    /**
     * Pay for work on rest days and holidays, overtime and work at night.
     */
    private function premiums(): void
    {
        $table = $this->rules->premiums();
        $isMonthly = $this->input->salaryType === SalaryType::Monthly;
        // 395 days per year already hold the premiums of the first eight hours.
        $hasPremiumsInSalary = $isMonthly && bccomp($this->input->daysPerYear, '395', 1) >= 0;
        $holidayPay = '0';
        $basicOnDaysOff = 0;

        foreach ($this->input->days as $day) {
            $rate = $this->input->earnsPremiums ? $table['worked'][$day->kind][$day->rest ? 1 : 0] : '1';
            $isWorked = $day->state === PayDay::WORKED;

            if (! $day->isWorkday()) {
                // The part paid with or without work: from the salary, or as
                // holiday pay.
                $unworked = $this->input->earnsPremiums || ! $isMonthly ? $table['unworked'][$day->kind] ?? '0' : '0';
                $inSalary = $this->isCovered($day) ? '1' : '0';
                $onLeave = Money::isPositive(bcadd($day->paidLeave, $day->unpaidLeave, 2));
                $guaranteed = $isMonthly
                    // The salary has the holidays of the year in it. Only the
                    // second holiday on one date is extra.
                    ? ($inSalary === '1' ? Money::max(bcsub($unworked, '1', 2), '0') : '0')
                    : (! $onLeave && ($day->holidayPay || $isWorked) ? $unworked : '0');
                $holidayPay = bcadd($holidayPay, $guaranteed, 2);

                if ($isWorked && ! $hasPremiumsInSalary) {
                    $extra = Money::atLeastZero(bcsub(bcsub($rate, $guaranteed, 2), $isMonthly ? $inSalary : '0', 2));
                    $this->addHours($day->kind === 'ordinary' ? 'rest_day' : 'holiday', $day->worked, $extra);

                    if ($inSalary === '0' && ! isset($table['unworked'][$day->kind])) {
                        $basicOnDaysOff += $day->worked;
                    }
                }
            }

            if ($this->input->earnsPremiums && $isWorked) {
                $overtime = Money::times($rate, $day->isWorkday() ? $table['overtime'] : $table['overtime_day_off']);
                $this->addHours('overtime', $day->overtime, $overtime);
                $this->addHours('night_differential', $day->night, Money::times($rate, $table['night']));
                $this->addHours('night_differential', $day->overtimeNight, Money::times($overtime, $table['night']));
            }
        }

        $daily = $this->input->rates->daily;
        $this->earn('holiday', 'Holiday pay', Money::round(Money::times($daily, $holidayPay)), self::days($holidayPay).' x '.Money::format($daily));

        $labels = [
            'holiday' => 'Holiday work', 'rest_day' => 'Rest day work', 'overtime' => 'Overtime', 'night_differential' => 'Night differential',
        ];

        foreach ($labels as $code => $label) {
            foreach ($this->hours as $group) {
                if ($group['code'] === $code) {
                    $this->earn($code, $label, $this->payFor($group['minutes'], $group['rate']), sprintf(
                        '%s x %s x %s%%',
                        self::hours($group['minutes']),
                        Money::format($this->input->rates->hourly),
                        self::number(Money::times($group['rate'], '100')),
                    ));
                }
            }
        }

        // The first 100% of these hours is basic pay, the rest is premium.
        $this->result->basicEarned = bcadd($this->result->basicEarned, $this->payFor($basicOnDaysOff, '1'), 2);
    }

    /**
     * Allowances, bonuses, leave paid in cash and changes made by hand.
     */
    private function extras(): void
    {
        foreach ($this->input->payItems as $item) {
            $this->result->add(
                'earning', $item->kind === PayItemKind::Bonus ? 'bonus' : 'allowance',
                $item->label, Money::round($item->amount), tax: $item->tax_treatment,
            );
        }

        foreach ($this->input->leaveCash as $line) {
            $this->result->add(
                'earning', 'leave_cash', "Unused {$line['name']} paid in cash",
                Money::round(Money::times($this->input->rates->daily, $line['days'])),
                self::days($line['days']).' x '.Money::format($this->input->rates->daily),
                TaxTreatment::Benefit, closingLineId: $line['id'],
            );
        }

        foreach ($this->input->adjustments as $adjustment) {
            if ($adjustment->kind === AdjustmentKind::Earning) {
                $this->result->add(
                    'earning', 'other_earning', $adjustment->label ?? 'Other earning', Money::round($adjustment->amount),
                    'Added by hand', $adjustment->tax_treatment ?? TaxTreatment::Taxable, adjustmentId: $adjustment->id,
                );
            }
        }
    }

    /**
     * Take this payroll's part of the month's contributions. What other
     * payrolls of the month took is subtracted, so the month always adds up.
     */
    private function contributions(): void
    {
        $month = MonthlyPay::from($this->input->rates->monthly, $this->input->periodEnd);
        $totals = [
            'sss_employee' => bcsub($month->sss, $month->mpf, 2),
            'sss_employer' => $month->sssEmployer,
            'sss_ec' => $month->sssEc,
            'mpf_employee' => $month->mpf,
            'mpf_employer' => $month->mpfEmployer,
            'philhealth_employee' => $month->philHealth,
            'philhealth_employer' => $month->philHealthEmployer,
            'pagibig_employee' => $month->pagIbig,
            'pagibig_employer' => $month->pagIbigEmployer,
        ];
        $isDeferred = array_any($this->input->adjustments, fn ($item) => $item->kind === AdjustmentKind::DeferContributions);
        $earned = Money::minus($this->result->gross(), $this->result->total('deduction'));
        $isLast = $this->input->isLastPay || $this->input->monthPosition >= $this->input->monthPeriods;

        if ($isDeferred || ! Money::isPositive($earned)) {
            $this->result->warnings[] = $isLast
                ? 'No contributions were taken, and this is the last payroll of the month. Settle them outside this payroll.'
                : 'No contributions were taken. They move to the next cut-off of the month.';

            return;
        }

        foreach ($totals as $key => $total) {
            $left = Money::atLeastZero(bcsub($total, $this->input->contributionsTaken[$key] ?? '0', 2));
            $this->result->contributions[$key] = match (true) {
                $isLast, $this->input->timing === ContributionTiming::First => $left,
                $this->input->timing === ContributionTiming::Last => '0.00',
                default => Money::min(Money::round(Money::divide($total, (string) $this->input->monthPeriods)), $left),
            };
        }

        $shares = $this->result->contributions;
        $this->result->add('contribution', 'sss', 'SSS', $shares['sss_employee']);
        $this->result->add('contribution', 'mpf', 'SSS provident fund (MPF)', $shares['mpf_employee']);
        $this->result->add('contribution', 'philhealth', 'PhilHealth', $shares['philhealth_employee']);
        $this->result->add('contribution', 'pagibig', 'Pag-IBIG', $shares['pagibig_employee']);
    }

    /**
     * Tax by the table for the pay frequency. A minimum wage earner pays none
     * on wages, holiday pay, overtime and night differential, but does on
     * other taxable pay (RA 9504).
     */
    private function withholdingTax(): void
    {
        $others = Money::sum(array_map(
            fn (array $line) => $line['amount'],
            array_filter($this->result->lines, fn (array $line) => $line['section'] === 'earning'
                && ! in_array($line['code'], self::TIME_LINES, true)
                && $line['tax_treatment'] === TaxTreatment::Taxable->value),
        ));
        $taxable = bcadd($others, self::benefitsOverLimit(
            $this->input->benefitsThisYear, $this->result->benefits(), $this->rules->benefitsLimit(),
        ), 2);

        if (! $this->input->isMinimumWageEarner) {
            $wages = Money::minus($this->result->totalOf(self::TIME_LINES), $this->result->total('deduction'));
            $taxable = Money::minus(bcadd($taxable, $wages, 2), $this->result->total('contribution'));
        }

        $this->result->taxable = Money::atLeastZero($taxable);
        $this->result->withholdingTax = $this->rules->withholdingTax($this->result->taxable, $this->input->frequency);
        $this->result->add('contribution', 'withholding_tax', 'Withholding tax', $this->result->withholdingTax);
    }

    /**
     * Get the part of new benefits that goes over the yearly limit.
     *
     * @param  numeric-string  $before
     * @param  numeric-string  $added
     * @param  numeric-string  $limit
     * @return numeric-string
     */
    public static function benefitsOverLimit(string $before, string $added, string $limit): string
    {
        return Money::minus(
            Money::atLeastZero(bcsub(bcadd($before, $added, 2), $limit, 2)),
            Money::atLeastZero(bcsub($before, $limit, 2)),
        );
    }

    /**
     * Loans and other deductions. They come after tax and do not lower it.
     */
    private function otherDeductions(): void
    {
        $deferred = [];

        foreach ($this->input->adjustments as $adjustment) {
            if ($adjustment->kind === AdjustmentKind::DeferLoan) {
                $deferred[] = $adjustment->payroll_loan_id;
            }
        }

        foreach ($this->input->loans as $loan) {
            if (in_array($loan->id, $deferred, true)) {
                continue;
            }

            $amount = Money::min($loan->amortization, $loan->balance);
            $this->result->add(
                'deduction', $loan->type->value, $loan->label ?? $loan->type->label(), $amount,
                'Balance after this: '.Money::format(Money::minus($loan->balance, $amount)), loanId: $loan->id,
            );
        }

        foreach ($this->input->adjustments as $adjustment) {
            if ($adjustment->kind === AdjustmentKind::Deduction) {
                $this->result->add(
                    'deduction', 'other_deduction', $adjustment->label ?? 'Other deduction', Money::round($adjustment->amount),
                    'Added by hand', adjustmentId: $adjustment->id,
                );
            }
        }
    }

    private function notes(): void
    {
        if (bccomp($this->result->net(), '0', 2) < 0) {
            $this->result->warnings[] = 'Deductions are more than the pay. Leave a loan or the contributions for a later payroll.';
        }
    }

    /**
     * Determine if a monthly salary already pays 100% of a day. With 365 days
     * per year it covers every day, with fewer it leaves out rest days.
     */
    private function isCovered(PayDay $day): bool
    {
        if ($this->input->salaryType !== SalaryType::Monthly) {
            return false;
        }

        if (bccomp($this->input->daysPerYear, '365', 1) >= 0) {
            return true;
        }

        $isSpecial = in_array($day->kind, ['special', 'double_special'], true);

        return ! $day->rest && ! ($isSpecial && in_array(self::number($this->input->daysPerYear), self::WITHOUT_SPECIAL_DAYS, true));
    }

    /**
     * @param  numeric-string  $rate
     */
    private function addHours(string $code, int $minutes, string $rate): void
    {
        if ($minutes > 0 && Money::isPositive($rate)) {
            $key = $code.' '.self::number($rate);
            $this->hours[$key] ??= ['code' => $code, 'minutes' => 0, 'rate' => $rate];
            $this->hours[$key]['minutes'] += $minutes;
        }
    }

    /**
     * @param  numeric-string  $rate
     * @return numeric-string
     */
    private function payFor(int $minutes, string $rate): string
    {
        return Money::round(Money::divide(Money::times($this->input->rates->hourly, (string) $minutes, $rate), '60'));
    }

    /**
     * @param  numeric-string  $amount
     */
    private function earn(string $code, string $label, string $amount, ?string $detail): void
    {
        $this->result->add('earning', $code, $label, $amount, $detail, TaxTreatment::Taxable);
    }

    /**
     * @param  numeric-string  $days
     */
    private static function days(string $days, string $kind = ''): string
    {
        return self::number($days)." {$kind}".(bccomp($days, '1', 4) === 0 ? 'day' : 'days');
    }

    /**
     * Write a number without trailing zeros.
     *
     * @param  numeric-string  $number
     */
    private static function number(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private static function hours(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return implode(' ', array_filter([$hours > 0 ? "{$hours} h" : null, $rest > 0 || $hours === 0 ? "{$rest} min" : null]));
    }
}
