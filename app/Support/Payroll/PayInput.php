<?php

namespace App\Support\Payroll;

use App\Enums\ContributionTiming;
use App\Enums\PayFrequency;
use App\Enums\SalaryType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollLoan;
use App\Models\PayrollPayItem;
use App\Support\PayRates;

/**
 * Everything one employee's pay for one period is worked out from.
 */
final readonly class PayInput
{
    /**
     * @param  numeric-string  $daysPerYear
     * @param  list<PayDay>  $days  The days of the period on which the person was employed
     * @param  bool  $wholePeriod  Employed on every day of the period
     * @param  bool  $isLastPay  Left the company in this period
     * @param  list<PayrollPayItem>  $payItems
     * @param  list<PayrollLoan>  $loans
     * @param  list<PayrollAdjustment>  $adjustments
     * @param  list<array{id: int, name: string, days: numeric-string}>  $leaveCash
     * @param  array<string, numeric-string>  $contributionsTaken  Already in other approved payrolls of the month
     * @param  numeric-string  $benefitsThisYear  13th month pay and other benefits already paid
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $periodEnd,
        public PayFrequency $frequency,
        public SalaryType $salaryType,
        public PayRates $rates,
        public string $daysPerYear,
        public array $days,
        public bool $wholePeriod = true,
        public bool $isLastPay = false,
        public int $monthPosition = 1,
        public int $monthPeriods = 1,
        public ContributionTiming $timing = ContributionTiming::Split,
        public bool $isMinimumWageEarner = false,
        public bool $earnsPremiums = true,
        public array $payItems = [],
        public array $loans = [],
        public array $adjustments = [],
        public array $leaveCash = [],
        public array $contributionsTaken = [],
        public string $benefitsThisYear = '0.00',
        public array $warnings = [],
    ) {}
}
