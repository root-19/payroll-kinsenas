<?php

namespace App\Support\Leave;

use App\Enums\EmploymentStatus;
use App\Enums\FirstYearLeave;
use App\Enums\LeaveEligibility;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;

/**
 * Applies the owner's rules on who gets yearly leave and how much.
 *
 * Maternity and paternity leave are due whatever the employment status:
 * RA 11210 and DOLE's 2024 Handbook on RA 8187. The rules here never limit them.
 */
final class LeavePolicy
{
    /**
     * Get the date someone starts to have this leave. Null while the rule is
     * regular employees only and they are not regular yet.
     */
    public static function eligibleFrom(Employee $employee, LeaveType $type): ?CarbonImmutable
    {
        $hired = CarbonImmutable::parse($employee->date_hired);

        if (in_array($type->law(), ['maternity', 'paternity'], true)) {
            return $hired;
        }

        return match ($type->eligibility ?? LeaveEligibility::Regular) {
            LeaveEligibility::Everyone => $hired,
            LeaveEligibility::Months => $hired->addMonthsNoOverflow($type->eligibility_months ?? 0),
            LeaveEligibility::Regular => $employee->employment_status === EmploymentStatus::Regular
                ? CarbonImmutable::parse($employee->regularized_on ?? $hired)
                : null,
        };
    }

    /**
     * Propose the days for a year, with the reason in words.
     *
     * @return array{days: float, reason: string, check: string|null}
     */
    public static function propose(Employee $employee, LeaveType $type, int $year): array
    {
        $full = (float) $type->days_per_year;
        $from = self::eligibleFrom($employee, $type);
        $start = CarbonImmutable::create($year, 1, 1);
        $reached = max(PayPeriods::today()->toDateString(), $start->toDateString());

        if ($from === null) {
            return ['days' => 0, 'reason' => 'Not regular yet.', 'check' => null];
        }

        $date = $from->format('M j, Y');

        if ($from->toDateString() > min($reached, "{$year}-12-31")) {
            return ['days' => 0, 'reason' => "Starts on {$date}.", 'check' => null];
        }

        $check = ($type->eligibility ?? LeaveEligibility::Regular) === LeaveEligibility::Regular
            && ! in_array($type->law(), ['maternity', 'paternity'], true)
            && $employee->regularized_on === null
                ? 'No date for becoming regular, so the date hired was used.'
                : null;

        if ($from->lte($start) || $type->first_year !== FirstYearLeave::Prorated) {
            return [
                'days' => $full,
                'reason' => $from->lte($start) ? 'Full year.' : "Full days, starting on {$date}.",
                'check' => $check,
            ];
        }

        $months = 13 - $from->month;

        return [
            'days' => self::prorate($full, $months),
            'reason' => "{$months} of 12 months, starting on {$date}.",
            'check' => $check,
        ];
    }

    /**
     * Get the share for the months left, to the nearest half day. The month
     * someone becomes eligible counts as a whole month.
     */
    public static function prorate(float $days, int $months): float
    {
        return round($days * $months / 12 * 2) / 2;
    }
}
