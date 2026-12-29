<?php

namespace App\Support\Attendance;

use App\Models\Company;
use App\Models\Employee;
use Illuminate\Support\Collection;

/**
 * The planned schedule of a period, for the weekly schedule and the portal.
 * What was recorded in attendance is not looked at.
 */
final class PlannedDays
{
    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, DaySchedule|null>> By employee ID and date. Null when not employed
     */
    public static function for(Company $company, Collection $employees, string $start, string $end): array
    {
        $ids = $employees->map(fn (Employee $employee) => $employee->id);
        $shifts = ShiftPlanner::during($company, $ids, $start, $end);
        $holidays = DailySheet::holidays($company, $start, $end);
        $leave = ApprovedLeave::during($company, $ids, $start, $end);
        $dates = ShiftPlan::dates($start, $end);
        $days = [];

        foreach ($employees as $employee) {
            $last = $employee->status->hasLeft() ? $employee->end_date?->toDateString() : null;

            foreach ($dates as $date) {
                $isEmployed = $date >= $employee->date_hired->toDateString() && ($last === null || $date <= $last);
                $days[$employee->id][$date] = $isEmployed ? DaySchedule::plan(
                    $date, ShiftPlanner::on($shifts->get($employee->id), $date), $holidays->get($date),
                    $leave->name($employee->id, $date), $leave->isHalfDay($employee->id, $date),
                ) : null;
            }
        }

        return $days;
    }

    /**
     * Count who is planned to work each shift on each day. People on leave for
     * the whole day are left out.
     *
     * @param  array<int, array<string, DaySchedule|null>>  $days
     * @return list<array{name: string, starts_at: string, ends_at: string, counts: array<string, int>}> By start time
     */
    public static function perShift(array $days): array
    {
        $shifts = [];

        foreach ($days as $dates) {
            foreach ($dates as $date => $day) {
                if ($day === null || ! $day->hasShift()) {
                    continue;
                }

                $shifts[$day->shiftId] ??= [
                    'name' => (string) $day->shiftName, 'starts_at' => (string) $day->startsAt, 'ends_at' => (string) $day->endsAt,
                    'counts' => array_fill_keys(array_keys($dates), 0),
                ];
                $isAway = $day->isRestDay || ($day->leaveName !== null && ! $day->isHalfDayLeave);
                $shifts[$day->shiftId]['counts'][$date] += $isAway ? 0 : 1;
            }
        }

        usort($shifts, fn (array $a, array $b) => [$a['starts_at'], $a['name']] <=> [$b['starts_at'], $b['name']]);

        return $shifts;
    }
}
