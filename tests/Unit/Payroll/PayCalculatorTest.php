<?php

namespace Tests\Unit\Payroll;

use App\Enums\ContributionTiming;
use App\Enums\PayFrequency;
use App\Enums\SalaryType;
use App\Enums\TaxTreatment;
use App\Models\PayrollPayItem;
use App\Support\MonthlyPay;
use App\Support\PayRates;
use App\Support\Payroll\Money;
use App\Support\Payroll\PayCalculator;
use App\Support\Payroll\PayDay;
use App\Support\Payroll\PayInput;
use App\Support\Payroll\PayResult;
use App\Support\Payroll\StatutoryRates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Examples worked out by hand from the DOLE handbook and the BIR, SSS,
 * PhilHealth and Pag-IBIG tables.
 */
class PayCalculatorTest extends TestCase
{
    /**
     * @param  numeric-string  $pay
     * @param  numeric-string  $daysPerYear
     * @param  list<PayDay>  $days
     */
    private function pay(SalaryType $type, string $pay, array $days, string $daysPerYear = '313', mixed ...$more): PayResult
    {
        return PayCalculator::calculate(new PayInput(...[
            'periodEnd' => '2026-12-15', 'frequency' => PayFrequency::SemiMonthly, 'salaryType' => $type,
            'rates' => PayRates::from($type, $pay, $daysPerYear), 'daysPerYear' => $daysPerYear, 'days' => $days,
            'monthPeriods' => 2, ...$more,
        ]));
    }

    /**
     * @return list<PayDay>
     */
    private function workdays(int $count): array
    {
        return array_fill(0, $count, new PayDay('2026-12-01', PayDay::WORKED, worked: 480));
    }

    /**
     * @return array<string, string>
     */
    private function lines(PayResult $result): array
    {
        $lines = [];

        foreach ($result->lines as $line) {
            $lines[$line['code']] = bcadd($lines[$line['code']] ?? '0', $line['amount'], 2);
        }

        return $lines;
    }

    /**
     * 800 a day is 100 an hour, so eight hours at 130% are 1,040.
     *
     * @return array<string, array{string, bool, string, string, string, string}>
     */
    public static function premiums(): array
    {
        // Eight hours, two hours of overtime, eight night hours, one night
        // hour of overtime.
        return [
            'ordinary day' => ['ordinary', false, '800.00', '250.00', '80.00', '12.50'],
            'rest day' => ['ordinary', true, '1040.00', '338.00', '104.00', '16.90'],
            'special day' => ['special', false, '1040.00', '338.00', '104.00', '16.90'],
            'special day on a rest day' => ['special', true, '1200.00', '390.00', '120.00', '19.50'],
            'two special days' => ['double_special', false, '1200.00', '390.00', '120.00', '19.50'],
            'two special days on a rest day' => ['double_special', true, '1560.00', '507.00', '156.00', '25.35'],
            'regular holiday' => ['regular', false, '1600.00', '520.00', '160.00', '26.00'],
            'regular holiday on a rest day' => ['regular', true, '2080.00', '676.00', '208.00', '33.80'],
            'two regular holidays' => ['double_regular', false, '2400.00', '780.00', '240.00', '39.00'],
            'two regular holidays on a rest day' => ['double_regular', true, '3120.00', '1014.00', '312.00', '50.70'],
        ];
    }

    #[DataProvider('premiums')]
    public function test_daily_and_hourly_pay_follow_the_premium_table(string $kind, bool $rest, string $day, string $overtime, string $night, string $overtimeNight): void
    {
        foreach ([[SalaryType::Daily, '800'], [SalaryType::Hourly, '100']] as [$type, $pay]) {
            $lines = $this->lines($this->pay($type, $pay, [new PayDay('2026-12-01', PayDay::WORKED, $kind, $rest, 480)]));
            $this->assertSame($day, bcadd(bcadd($lines['regular'] ?? '0', $lines['holiday'] ?? '0', 2), $lines['rest_day'] ?? '0', 2));

            $lines = $this->lines($this->pay($type, $pay, [
                new PayDay('2026-12-01', PayDay::WORKED, $kind, $rest, 480, overtime: 120, night: 480),
            ]));
            $this->assertSame($overtime, $lines['overtime']);
            $this->assertSame($night, $lines['night_differential']);

            $lines = $this->lines($this->pay($type, $pay, [
                new PayDay('2026-12-01', PayDay::WORKED, $kind, $rest, 480, overtime: 60, overtimeNight: 60),
            ]));
            $this->assertSame($overtimeNight, $lines['night_differential']);
        }
    }

    public function test_regular_holidays_without_work(): void
    {
        $holiday = fn (string $kind, bool $paid = true) => $this->lines($this->pay(SalaryType::Daily, '800', [
            new PayDay('2026-12-25', PayDay::OFF, $kind, holidayPay: $paid),
        ]));

        $this->assertSame('800.00', $holiday('regular')['holiday']);
        $this->assertSame('1600.00', $holiday('double_regular')['holiday']);
        $this->assertArrayNotHasKey('holiday', $holiday('regular', false));
        $this->assertArrayNotHasKey('holiday', $holiday('special'));
    }

    public function test_work_for_part_of_a_regular_holiday_adds_only_those_hours(): void
    {
        // The day's 100% plus four hours at another 100%.
        $lines = $this->lines($this->pay(SalaryType::Daily, '800', [new PayDay('2026-12-25', PayDay::WORKED, 'regular', worked: 240, holidayPay: false)]));

        $this->assertSame('1200.00', $lines['holiday']);
    }

    /**
     * 26,083.33 x 12 / 313 = 1,000.00 a day and 125.00 an hour.
     *
     * @return array<string, array{string, bool, string|null, string}>
     */
    public static function monthlyPremiums(): array
    {
        return [
            // The salary of 313 days covers holidays, but not rest days.
            'regular holiday' => ['regular', false, '1000.00', '313'],
            'special day' => ['special', false, '300.00', '313'],
            'rest day' => ['ordinary', true, '1300.00', '313'],
            'regular holiday on a rest day' => ['regular', true, '2600.00', '313'],
            'two regular holidays' => ['double_regular', false, '2000.00', '313'],
            // 395 days already hold the premiums.
            'premiums in the salary' => ['regular', false, null, '395'],
        ];
    }

    #[DataProvider('monthlyPremiums')]
    public function test_monthly_pay_adds_what_the_salary_does_not_cover(string $kind, bool $rest, ?string $extra, string $daysPerYear): void
    {
        $lines = $this->lines($this->pay(
            SalaryType::Monthly, $daysPerYear === '313' ? '26083.33' : '32916.67',
            [...$this->workdays(10), new PayDay('2026-12-08', PayDay::WORKED, $kind, $rest, 480)], $daysPerYear,
        ));

        $this->assertSame($extra, $lines['holiday'] ?? $lines['rest_day'] ?? null);
    }

    public function test_monthly_pay_with_365_days_covers_rest_days_and_with_305_not_special_days(): void
    {
        // 30,416.67 x 12 / 365 = 1,000.00.
        $lines = $this->lines($this->pay(SalaryType::Monthly, '30416.67', [new PayDay('2026-12-06', PayDay::WORKED, 'ordinary', true, 480)], '365'));
        $this->assertSame('300.00', $lines['rest_day']);

        // 25,416.67 x 12 / 305 = 1,000.00.
        $lines = $this->lines($this->pay(SalaryType::Monthly, '25416.67', [new PayDay('2026-12-08', PayDay::WORKED, 'special', false, 480)], '305'));
        $this->assertSame('1300.00', $lines['holiday']);
    }

    public function test_a_monthly_payslip(): void
    {
        $result = $this->pay(SalaryType::Monthly, '26083.33', [
            ...$this->workdays(8),
            new PayDay('2026-12-09', PayDay::WORKED, worked: 450, late: 30, overtime: 120),
            new PayDay('2026-12-10', PayDay::WORKED, worked: 420, undertime: 60),
            new PayDay('2026-12-11', PayDay::ABSENT),
        ]);

        // SSS credit 26,000: 5% is 1,300, of which 1,000 is regular SSS.
        // PhilHealth 652.08, Pag-IBIG 200. Half of each per cut-off. Taxable is
        // 13,041.67 + 312.50 - 1,187.50 - 1,076.04 = 11,090.63, and tax is 15%
        // of what exceeds 10,417.
        $this->assertEquals([
            'basic' => '13041.67', 'overtime' => '312.50', 'absence' => '1000.00', 'late' => '62.50', 'undertime' => '125.00',
            'sss' => '500.00', 'mpf' => '150.00', 'philhealth' => '326.04', 'pagibig' => '100.00', 'withholding_tax' => '101.04',
        ], $this->lines($result));
        $this->assertSame('13354.17', $result->gross());
        $this->assertSame('11854.17', $result->basicEarned);
        $this->assertSame('10989.59', $result->net());
        $this->assertSame('1000.00', $result->contributions['sss_employer']);
        $this->assertSame('300.00', $result->contributions['mpf_employer']);
        $this->assertSame('15.00', $result->contributions['sss_ec']);
    }

    public function test_part_of_a_period_is_paid_by_the_day(): void
    {
        $result = $this->pay(SalaryType::Monthly, '26083.33', $this->workdays(5), wholePeriod: false);
        $this->assertSame('5000.00', $this->lines($result)['basic']);
    }

    public function test_someone_absent_all_period_gets_nothing_and_owes_nothing(): void
    {
        $result = $this->pay(SalaryType::Monthly, '26083.33', array_fill(0, 12, new PayDay('2026-12-01', PayDay::ABSENT)));

        $this->assertSame('0.00', $result->net());
        $this->assertSame([], $result->contributions);
        $this->assertNotSame([], $result->warnings);
    }

    public function test_leave_and_half_days(): void
    {
        $days = [
            new PayDay('2026-12-01', PayDay::OFF, paidLeave: '1'),
            new PayDay('2026-12-02', PayDay::OFF, unpaidLeave: '1'),
            new PayDay('2026-12-03', PayDay::WORKED, worked: 240, paidLeave: '0.5'),
            new PayDay('2026-12-04', PayDay::ABSENT, unpaidLeave: '0.5'),
            ...$this->workdays(4),
        ];

        // Days: 4.5 worked and 1.5 of paid leave.
        $daily = $this->lines($this->pay(SalaryType::Daily, '800', $days));
        $this->assertSame(['3600.00', '1200.00'], [$daily['regular'], $daily['paid_leave']]);

        // The salary loses one day of unpaid leave and the day that was half
        // unpaid leave, half absence.
        $this->assertSame('2000.00', $this->lines($this->pay(SalaryType::Monthly, '26083.33', $days))['absence']);

        $hourly = $this->lines($this->pay(SalaryType::Hourly, '100', $days));
        $this->assertSame(['3600.00', '1200.00'], [$hourly['regular'], $hourly['paid_leave']]);
    }

    public function test_a_missed_minute_follows_the_length_of_the_shift(): void
    {
        // One hour of a four-hour shift is a quarter of the day.
        $lines = $this->lines($this->pay(SalaryType::Daily, '800', [new PayDay('2026-12-01', PayDay::WORKED, worked: 180, shift: 240, late: 60)]));

        $this->assertSame('200.00', $lines['late']);
    }

    public function test_managers_get_no_premiums(): void
    {
        $lines = $this->lines($this->pay(SalaryType::Monthly, '26083.33', [
            ...$this->workdays(5), new PayDay('2026-12-08', PayDay::WORKED, 'regular', worked: 480, overtime: 60, night: 60),
        ], earnsPremiums: false));

        $this->assertSame([], array_intersect(array_keys($lines), ['holiday', 'overtime', 'night_differential']));
    }

    #[DataProvider('timings')]
    public function test_contributions_add_up_to_the_month(ContributionTiming $timing, int $periods): void
    {
        $month = MonthlyPay::from('26083.33');
        $taken = array_fill_keys(PayResult::CONTRIBUTIONS, '0.00');

        for ($position = 1; $position <= $periods; $position++) {
            $result = $this->pay(SalaryType::Monthly, '26083.33', $this->workdays(5), timing: $timing, monthPosition: $position, monthPeriods: $periods, contributionsTaken: $taken);
            $took = Money::sum($result->contributions);

            if ($timing !== ContributionTiming::Split) {
                $this->assertSame($position === ($timing === ContributionTiming::First ? 1 : $periods), bccomp($took, '0', 2) > 0);
            }

            foreach ($taken as $key => $amount) {
                $taken[$key] = bcadd($amount, $result->contributions[$key], 2);
            }
        }

        $this->assertSame($month->sss, bcadd($taken['sss_employee'], $taken['mpf_employee'], 2));
        $this->assertSame([
            $month->mpf, $month->sssEmployer, $month->mpfEmployer, $month->sssEc, $month->philHealth,
            $month->philHealthEmployer, $month->pagIbig, $month->pagIbigEmployer,
        ], array_map(fn (string $key) => $taken[$key], [
            'mpf_employee', 'sss_employer', 'mpf_employer', 'sss_ec', 'philhealth_employee',
            'philhealth_employer', 'pagibig_employee', 'pagibig_employer',
        ]));
    }

    /**
     * @return array<string, array{ContributionTiming, int}>
     */
    public static function timings(): array
    {
        $cases = [];

        foreach (ContributionTiming::cases() as $timing) {
            foreach ([1, 2, 4, 5] as $periods) {
                $cases["{$timing->value}, {$periods}"] = [$timing, $periods];
            }
        }

        return $cases;
    }

    public function test_the_last_payroll_takes_what_an_earlier_one_missed(): void
    {
        $result = $this->pay(SalaryType::Monthly, '26083.33', $this->workdays(5), timing: ContributionTiming::First, monthPosition: 2);
        $this->assertSame('200.00', $result->contributions['pagibig_employee']);
    }

    /**
     * @return array<string, array{PayFrequency, string, string}>
     */
    public static function taxes(): array
    {
        return [
            'weekly, no tax' => [PayFrequency::Weekly, '4808', '0.00'],
            'weekly, 15%' => [PayFrequency::Weekly, '7692', '432.60'],
            'weekly, 20%' => [PayFrequency::Weekly, '15385', '1971.20'],
            'weekly, 25%' => [PayFrequency::Weekly, '38462', '7740.45'],
            'weekly, 30%' => [PayFrequency::Weekly, '153846', '42355.65'],
            'twice a month, no tax' => [PayFrequency::SemiMonthly, '10417', '0.00'],
            'twice a month, 15%' => [PayFrequency::SemiMonthly, '16667', '937.50'],
            'twice a month, 20%' => [PayFrequency::SemiMonthly, '33333', '4270.70'],
            'twice a month, 25%' => [PayFrequency::SemiMonthly, '83333', '16770.70'],
            'twice a month, 30%' => [PayFrequency::SemiMonthly, '333333', '91770.70'],
            'twice a month, 35%' => [PayFrequency::SemiMonthly, '333433', '91805.70'],
            'monthly, 20%' => [PayFrequency::Monthly, '33433', '1895.00'],
        ];
    }

    /**
     * Each bracket ends where the next one starts, so both must agree there.
     */
    #[DataProvider('taxes')]
    public function test_withholding_tax_by_frequency(PayFrequency $frequency, string $taxable, string $tax): void
    {
        $this->assertSame($tax, StatutoryRates::on('2026-12-15')->withholdingTax($taxable, $frequency));
    }

    public function test_minimum_wage_earners_pay_tax_only_on_other_taxable_pay(): void
    {
        $bonus = fn (string $amount) => [(new PayrollPayItem)->forceFill([
            'kind' => 'allowance', 'label' => 'Commission', 'amount' => $amount, 'tax_treatment' => TaxTreatment::Taxable,
        ])];
        $days = [...$this->workdays(12), new PayDay('2026-12-14', PayDay::WORKED, 'regular', worked: 480, overtime: 240)];

        $exempt = $this->pay(SalaryType::Daily, '1200', $days, isMinimumWageEarner: true);
        $this->assertSame('0.00', $exempt->withholdingTax);
        $this->assertNotSame('0.00', $this->pay(SalaryType::Daily, '1200', $days)->withholdingTax);

        // 15% of the 1,000 over 10,417.
        $this->assertSame('150.00', $this->pay(SalaryType::Daily, '1200', $days, isMinimumWageEarner: true, payItems: $bonus('11417'))->withholdingTax);
    }

    public function test_benefits_are_tax_free_up_to_the_yearly_limit(): void
    {
        $this->assertSame('0.00', PayCalculator::benefitsOverLimit('0', '90000', '90000'));
        $this->assertSame('5000.00', PayCalculator::benefitsOverLimit('85000', '10000', '90000'));
        $this->assertSame('10000.00', PayCalculator::benefitsOverLimit('95000', '10000', '90000'));
    }

    public function test_weekly_salary(): void
    {
        // 26,000 x 12 / 52.
        $this->assertSame('6000.00', PayCalculator::periodSalary('26000', PayFrequency::Weekly, 1));
        $this->assertSame(['13000.01', '13000.00'], [
            PayCalculator::periodSalary('26000.01', PayFrequency::SemiMonthly, 1), PayCalculator::periodSalary('26000.01', PayFrequency::SemiMonthly, 2),
        ]);
    }
}
