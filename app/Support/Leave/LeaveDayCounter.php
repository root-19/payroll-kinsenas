<?php

namespace App\Support\Leave;

use App\Enums\HalfDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\Attendance\ShiftPlanner;
use Carbon\CarbonImmutable;

/**
 * Counts the days of a leave.
 *
 * Most leave uses work days: rest days of the employee's shift and the
 * company's non-working holidays are skipped. An overnight shift counts on the
 * date it starts. Leave in calendar days, such as maternity, counts every day.
 */
final class LeaveDayCounter
{
    private const array WEEKDAYS = [1, 2, 3, 4, 5];

    public static function count(Company $company, Employee $employee, LeaveType $type, string $start, string $end, ?HalfDay $half = null): LeaveCount
    {
        $weight = $half === null ? 1.0 : 0.5;
        $dates = [];

        for ($date = CarbonImmutable::parse($start); $date->toDateString() <= $end; $date = $date->addDay()) {
            $dates[] = $date;
        }

        if ($type->counts_calendar_days === true) {
            return new LeaveCount(array_fill_keys(array_map(fn ($date) => $date->toDateString(), $dates), $weight), []);
        }

        $assignments = ShiftPlanner::during($company, [$employee->id], $start, $end)->get($employee->id);
        $holidays = $company->holidays()->whereBetween('date', [$start, $end])->get()
            ->filter(fn ($holiday) => $holiday->type->isNonWorking())
            ->pluck('name', 'date');

        // Without an assigned shift, the company's only shift is the best guess.
        $shifts = $company->workShifts()->where('is_active', true)->limit(2)->get();
        $fallback = $shifts->count() === 1 ? $shifts->first() : null;

        $days = [];
        $skipped = [];
        $guessed = false;

        foreach ($dates as $date) {
            $day = $date->toDateString();
            $shift = ShiftPlanner::on($assignments, $day);
            $guessed = $guessed || $shift === null;
            $workDays = $shift->work_days ?? $fallback->work_days ?? self::WEEKDAYS;

            if (! in_array($date->dayOfWeekIso, $workDays)) {
                $skipped[] = ['date' => $day, 'reason' => 'Rest day'];
            } elseif ($holidays->has($day)) {
                $skipped[] = ['date' => $day, 'reason' => (string) $holidays->get($day)];
            } else {
                $days[$day] = $weight;
            }
        }

        $pattern = $fallback === null ? 'Monday to Friday was used as work days' : "the work days of {$fallback->name} were used";

        return new LeaveCount($days, $skipped, $guessed ? "No shift is assigned for these dates, so {$pattern}." : null);
    }
}
