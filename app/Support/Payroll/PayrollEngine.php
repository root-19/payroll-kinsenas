<?php

namespace App\Support\Payroll;

use App\Enums\AdjustmentKind;
use App\Enums\PayrollRunType;
use App\Enums\TaxTreatment;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLoan;
use App\Models\PayrollPayItem;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Support\Attendance\DailySheet;
use App\Support\Leave\LeaveYearEnd;
use App\Support\MonthlyPay;
use App\Support\PrivateNumber;
use Carbon\CarbonImmutable;

/**
 * Gathers the input of a payroll and works out everyone's pay. It saves
 * nothing: PayrollRuns does.
 *
 * @phpstan-type Computed array{columns: array<string, mixed>, result: PayResult}
 */
final class PayrollEngine
{
    /**
     * @return list<Computed>
     */
    public static function compute(Company $company, PayrollRun $run): array
    {
        $employees = [];

        foreach (DailySheet::employedDuring($company, $run->period_start, $run->period_end)
            ->with(['department:id,name', 'position:id,title'])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get() as $employee) {
            $employees[] = $employee->setRelation('company', $company);
        }

        $adjustments = [];

        foreach ($run->adjustments()->orderBy('id')->get() as $adjustment) {
            $adjustments[$adjustment->employee_id][] = $adjustment;
        }

        return $run->type === PayrollRunType::Regular
            ? self::regular($company, $run, $employees, $adjustments)
            : self::thirteenthMonth($company, $run, $employees, $adjustments);
    }

    /**
     * @param  list<Employee>  $employees
     * @param  array<int, list<PayrollAdjustment>>  $adjustments
     * @return list<Computed>
     */
    private static function regular(Company $company, PayrollRun $run, array $employees, array $adjustments): array
    {
        $ids = array_map(fn (Employee $employee) => $employee->id, $employees);
        $days = PayDays::load($company, $ids, $run->period_start, $run->period_end, $run->unrecorded_as);
        $profiles = self::profiles($company);
        $taken = YearToDate::contributionsOf($company, $run->contribution_month, $run);
        $year = YearToDate::paidIn($company, (int) substr($run->payday, 0, 4), $run);
        $payItems = $loans = $leaveCash = $computed = [];

        foreach (PayrollPayItem::query()->where('company_id', $company->id)
            ->paidIn($run->period_start, $run->period_end)->orderBy('id')->get() as $item) {
            $payItems[$item->employee_id][] = $item;
        }

        foreach (PayrollLoan::query()->where('company_id', $company->id)
            ->where('balance', '>', 0)->where('is_paused', false)
            ->where('starts_on', '<=', $run->payday)->orderBy('id')->get() as $loan) {
            $loans[$loan->employee_id][] = $loan;
        }

        if ($run->includes_leave_cash) {
            foreach (LeaveYearEnd::unpaidCash($company) as $line) {
                $leaveCash[$line->employee_id][] = ['id' => $line->id, 'name' => $line->leaveType->name, 'days' => $line->cash_days];
            }
        }

        foreach ($employees as $employee) {
            $id = $employee->id;
            $daysPerYear = self::daysPerYear($employee);
            $worked = $days->for($employee, $daysPerYear);
            $endDate = $employee->end_date?->toDateString();
            $profile = $profiles[$id] ?? null;

            $result = PayCalculator::calculate(new PayInput(
                periodEnd: $run->period_end,
                frequency: $run->frequency,
                salaryType: $employee->salary_type,
                rates: $employee->rates(),
                daysPerYear: $daysPerYear,
                days: $worked['days'],
                wholePeriod: $employee->date_hired->toDateString() <= $run->period_start && ($endDate === null || $endDate >= $run->period_end),
                isLastPay: $endDate !== null && $endDate <= $run->period_end,
                monthPosition: $run->month_position,
                monthPeriods: $run->month_periods,
                timing: $run->contribution_timing,
                isMinimumWageEarner: $profile->is_minimum_wage_earner ?? false,
                earnsPremiums: $profile->earns_premiums ?? true,
                payItems: $payItems[$id] ?? [],
                loans: $loans[$id] ?? [],
                adjustments: $adjustments[$id] ?? [],
                leaveCash: $leaveCash[$id] ?? [],
                contributionsTaken: $taken[$id] ?? [],
                benefitsThisYear: $year[$id]['benefits'] ?? '0.00',
                warnings: $worked['warnings'],
            ));

            $computed[] = self::computed($employee, $profile, $result, array_map(
                fn (PayDay $day) => $day->toArray(), $worked['days'],
            ));
        }

        return $computed;
    }

    /**
     * 13th month pay: one twelfth of the basic salary earned in the calendar
     * year (PD 851; DOLE handbook, chapter on thirteenth-month pay). Basic pay
     * comes from approved payrolls. Cut-offs of the year that are not approved
     * yet are estimated at the full rate, and the owner can add pay earned
     * before the company used these payrolls.
     *
     * @param  list<Employee>  $employees
     * @param  array<int, list<PayrollAdjustment>>  $adjustments
     * @return list<Computed>
     */
    private static function thirteenthMonth(Company $company, PayrollRun $run, array $employees, array $adjustments): array
    {
        $earned = YearToDate::basicEarnedIn($company, $run->year());
        $year = YearToDate::paidIn($company, (int) substr($run->payday, 0, 4), $run);
        $profiles = self::profiles($company);
        $rules = StatutoryRates::on($run->payday);
        $approved = ApprovedPayroll::runs($company)->where('type', PayrollRunType::Regular)
            ->whereBetween('period_end', [$run->period_start, $run->period_end])
            ->orderBy('period_start')->get(['id', 'period_start', 'period_end']);
        $lastEnd = $approved->last()?->period_end;
        $schedule = $company->payrollSchedule;
        // Without approved payrolls, estimate from the cut-off of the payday.
        $remaining = $schedule === null ? [] : array_values(array_filter(
            PayCalendar::between($company, $schedule, $run->period_start, $run->period_end),
            fn (array $period) => $lastEnd === null ? $period['end'] >= $run->payday : $period['start'] > $lastEnd,
        ));
        $firstStart = $approved->first()->period_start ?? $remaining[0]['start'] ?? null;
        $computed = [];

        foreach ($employees as $employee) {
            $id = $employee->id;
            $mine = $adjustments[$id] ?? [];
            $result = new PayResult;
            $monthly = $employee->rates()->monthly;
            $hired = $employee->date_hired->toDateString();
            $left = $employee->end_date?->toDateString();
            $recorded = $earned[$id]['basic_earned'] ?? '0.00';
            $estimate = Money::sum(array_map(
                fn (array $period) => $hired <= $period['start'] && ($left === null || $left >= $period['end'])
                    ? PayCalculator::periodSalary($monthly, $run->frequency, $period['position'])
                    : '0.00',
                $remaining,
            ));
            $other = Money::sum(array_map(
                fn (PayrollAdjustment $adjustment) => $adjustment->kind === AdjustmentKind::OtherBasic ? $adjustment->amount : '0.00',
                $mine,
            ));
            $basis = Money::atLeastZero(Money::sum([$recorded, $estimate, $other]));
            $parts = implode(' + ', array_filter([
                Money::isZero($recorded) ? null : Money::format($recorded).' from approved payrolls',
                Money::isZero($estimate) ? null : Money::format($estimate).' estimated for later cut-offs',
                Money::isZero($other) ? null : Money::format($other).' entered by hand',
            ]));
            $result->add('earning', 'thirteenth_month', '13th month pay', Money::round(Money::divide($basis, '12')), "({$parts}) / 12", TaxTreatment::Benefit);
            self::byHand($result, $mine, AdjustmentKind::Earning);

            // Tax on the part over the limit, as an addition to a normal
            // month. The year-end adjustment settles the difference.
            $result->taxable = bcadd(
                PayCalculator::benefitsOverLimit($year[$id]['benefits'] ?? '0.00', $result->benefits(), $rules->benefitsLimit()),
                $result->total('earning', TaxTreatment::Taxable), 2,
            );
            $usual = $profiles[$id]->is_minimum_wage_earner ?? false ? '0.00' : self::usualTaxable($monthly, $run->payday);
            $result->withholdingTax = Money::minus($rules->withholdingTax(bcadd($usual, $result->taxable, 2)), $rules->withholdingTax($usual));
            $result->add('contribution', 'withholding_tax', 'Withholding tax', $result->withholdingTax);
            self::byHand($result, $mine, AdjustmentKind::Deduction);

            if ($firstStart !== null && max($hired, $run->period_start) < $firstStart && Money::isZero($other)) {
                $result->warnings[] = 'There are no payrolls here before '.CarbonImmutable::parse($firstStart)->format('j M Y').'. Add the basic pay earned earlier in the year.';
            }

            if ($left !== null) {
                $result->warnings[] = 'Left on '.CarbonImmutable::parse($left)->format('j M Y').'. Check that this was not already part of the final pay.';
            }

            if (bccomp($result->net(), '0', 2) < 0) {
                $result->warnings[] = 'Deductions are more than the pay.';
            }

            $computed[] = self::computed($employee, $profiles[$id] ?? null, $result, []);
        }

        return $computed;
    }

    /**
     * @param  list<PayrollAdjustment>  $adjustments
     */
    private static function byHand(PayResult $result, array $adjustments, AdjustmentKind $kind): void
    {
        $isEarning = $kind === AdjustmentKind::Earning;

        foreach ($adjustments as $adjustment) {
            if ($adjustment->kind === $kind) {
                $result->add(
                    $kind->value, "other_{$kind->value}", $adjustment->label ?? "Other {$kind->value}", $adjustment->amount, 'Added by hand',
                    $isEarning ? $adjustment->tax_treatment ?? TaxTreatment::Taxable : null, adjustmentId: $adjustment->id,
                );
            }
        }
    }

    /**
     * @param  numeric-string  $monthly
     * @return numeric-string
     */
    private static function usualTaxable(string $monthly, string $date): string
    {
        $pay = MonthlyPay::from($monthly, $date);

        return Money::atLeastZero(Money::minus($pay->gross, Money::sum([$pay->sss, $pay->philHealth, $pay->pagIbig])));
    }

    /**
     * @return numeric-string
     */
    private static function daysPerYear(Employee $employee): string
    {
        return $employee->work_days_per_year ?? $employee->company->workDaysPerYear();
    }

    /**
     * @return array<int, PayrollProfile> By employee ID
     */
    private static function profiles(Company $company): array
    {
        $profiles = [];

        foreach (PayrollProfile::query()->where('company_id', $company->id)->get() as $profile) {
            $profiles[$profile->employee_id] = $profile;
        }

        return $profiles;
    }

    /**
     * Copy what the payslip shows, so that later edits do not change it.
     *
     * @param  list<array<string, mixed>>  $days
     * @return Computed
     */
    private static function computed(Employee $employee, ?PayrollProfile $profile, PayResult $result, array $days): array
    {
        $rates = $employee->rates();
        $masked = [];

        foreach (PrivateNumber::FIELDS as $field) {
            /** @var string|null $number */
            $number = $employee->getAttribute($field);
            $masked[$field] = PrivateNumber::mask($number);
        }

        return [
            'columns' => [
                'employee_id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'employee_name' => $employee->fullName(),
                'list_name' => $employee->listName(),
                'department_id' => $employee->department_id,
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'salary_type' => $employee->salary_type->value,
                'monthly_rate' => $rates->monthly,
                'daily_rate' => $rates->daily,
                'hourly_rate' => $rates->hourly,
                'work_days_per_year' => self::daysPerYear($employee),
                'is_minimum_wage_earner' => $profile->is_minimum_wage_earner ?? false,
                'masked_numbers' => $masked,
                ...$result->toColumns(),
                'days' => $days,
                'warnings' => $result->warnings,
            ],
            'result' => $result,
        ];
    }
}
