<?php

namespace App\Support\Payroll;

use App\Enums\AttendanceStatus;
use App\Enums\HolidayType;
use App\Enums\OvertimeStatus;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ShiftAssignment;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DaySchedule;
use App\Support\Attendance\ShiftPlanner;
use App\Support\Leave\LeaveDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Turns attendance, approved leave, shifts and holidays into pay days.
 *
 * - A day belongs to the date its shift starts, also after midnight. So does
 *   a holiday: the DOLE handbook has no rule for shifts that cross midnight.
 * - Holidays come from the holiday list, which can have two on one date. A
 *   regular holiday counts over a special day on the same date.
 * - Approved leave counts as leave, whatever attendance says. A conflict gives
 *   a warning.
 * - Night work without recorded break times counts the break as daytime.
 *
 * @phpstan-type LeaveEntry array{request_id: int, leave_type_id: int, name: string, is_paid: bool, half_day: string|null}
 */
final class PayDays
{
    /**
     * Days before the period that can decide on the pay of a holiday in it.
     */
    private const int LOOK_BACK = 14;

    private const int DAY = 1440;

    /**
     * @param  array<int, array<string, AttendanceRecord>>  $records  By employee ID and date
     * @param  array<int, array<string, non-empty-list<LeaveEntry>>>  $leave
     * @param  Collection<int, Collection<int, ShiftAssignment>>  $shifts
     * @param  array<string, list<Holiday>>  $holidays  By date
     */
    private function __construct(
        private readonly string $start,
        private readonly string $end,
        private readonly ?string $unrecordedAs,
        private readonly array $records,
        private readonly array $leave,
        private readonly Collection $shifts,
        private readonly array $holidays,
    ) {}

    /**
     * @param  list<int>  $employeeIds
     */
    public static function load(Company $company, array $employeeIds, string $start, string $end, ?string $unrecordedAs): self
    {
        $from = CarbonImmutable::parse($start)->subDays(self::LOOK_BACK)->toDateString();
        $records = [];
        $holidays = [];

        foreach (array_chunk($employeeIds, 500) as $ids) {
            foreach (AttendanceRecord::query()->where('company_id', $company->id)
                ->whereIn('employee_id', $ids)->whereBetween('work_date', [$from, $end])->get() as $record) {
                $records[$record->employee_id][$record->work_date] = $record;
            }
        }

        // One more day, for night shifts that end on a holiday.
        $after = CarbonImmutable::parse($end)->addDay()->toDateString();

        foreach ($company->holidays()->whereBetween('date', [$from, $after])->orderBy('id')->get() as $holiday) {
            $holidays[$holiday->date][] = $holiday;
        }

        return new self(
            $start, $end, $unrecordedAs, $records,
            LeaveDays::forDates($company, $employeeIds, $from, $end),
            ShiftPlanner::during($company, $employeeIds, $from, $end),
            $holidays,
        );
    }

    /**
     * Get the days of the period on which the person was employed.
     *
     * @param  numeric-string  $daysPerYear
     * @return array{days: list<PayDay>, warnings: list<string>}
     */
    public function for(Employee $employee, string $daysPerYear): array
    {
        $days = [];
        $noted = [];
        $last = min($this->end, $employee->end_date?->toDateString() ?? $this->end);

        for ($date = CarbonImmutable::parse(max($this->start, $employee->date_hired->toDateString())); $date->toDateString() <= $last; $date = $date->addDay()) {
            [$day, $notes] = $this->day($employee, $date->toDateString(), $daysPerYear);
            $days[] = $day;

            foreach ($notes as $note) {
                $noted[$note][] = $date->format('j M');
            }
        }

        $warnings = [];

        foreach ($noted as $note => $dates) {
            $shown = array_slice($dates, 0, 5);
            $more = count($dates) - count($shown);
            $warnings[] = $note.' '.implode(', ', $shown).($more > 0 ? " and {$more} more" : '').'.';
        }

        return ['days' => $days, 'warnings' => $warnings];
    }

    /**
     * @param  numeric-string  $daysPerYear
     * @return array{PayDay, list<string>}
     */
    private function day(Employee $employee, string $date, string $daysPerYear): array
    {
        $notes = [];
        $record = $this->records[$employee->id][$date] ?? null;
        $entries = $this->leave[$employee->id][$date] ?? [];
        [$kind, $holiday] = $this->holiday($date);
        $rest = $this->isRestDay($employee, $date, $daysPerYear);
        [$paid, $unpaid] = self::leaveShares($entries);
        $onLeave = bcadd($paid, $unpaid, 2);
        $isWorkday = ! $rest && $kind === 'ordinary';
        $shift = ShiftPlanner::on($this->shifts->get($employee->id), $date);
        $minutes = $record?->shift_starts_at !== null
            ? max(1, DaySchedule::recorded($record)->hasShift() ? self::paidMinutes($record) : AttendanceCalculator::NORMAL_DAY)
            : ($shift?->paidMinutes() ?? AttendanceCalculator::NORMAL_DAY);
        $isPresent = $record?->status === AttendanceStatus::Present;
        $isComplete = $isPresent && ! $record->isIncomplete();
        $assumed = false;

        if ($shift === null && $record?->shift_starts_at === null && $isWorkday) {
            $notes[] = 'No shift is assigned, so rest days are a guess:';
        }

        if ($record !== null && $isPresent && $record->holiday_type?->isNonWorking() === true && $kind === 'ordinary') {
            $notes[] = 'The holiday was removed after attendance was saved. Save attendance again:';
        } elseif ($isPresent && $kind !== 'ordinary' && $record->holiday_type?->isNonWorking() !== true) {
            $notes[] = 'The holiday was added after attendance was saved. Save attendance again:';
        }

        // A whole day of leave leaves nothing to look up in attendance.
        if (bccomp($onLeave, '1', 2) >= 0) {
            if ($record !== null && $record->status !== AttendanceStatus::OnLeave && ($isPresent || $isWorkday)) {
                $notes[] = 'Approved leave, but attendance says something else. Counted as leave:';
            }

            return [new PayDay(
                $date, PayDay::OFF, $kind, $rest, shift: $minutes, paidLeave: $paid, unpaidLeave: $unpaid,
                holiday: $holiday, leave: self::leaveName($entries),
            ), $notes];
        }

        $state = match (true) {
            $isComplete => PayDay::WORKED,
            ! $isWorkday => PayDay::OFF,
            $record?->status === AttendanceStatus::Absent => PayDay::ABSENT,
            // The owner marked it as a day off.
            $record?->status === AttendanceStatus::RestDay => PayDay::OFF,
            default => PayDay::UNRECORDED,
        };

        if ($record?->status === AttendanceStatus::RestDay && $isWorkday) {
            $rest = true;
        }

        if ($isPresent && ! $isComplete) {
            $notes[] = 'A time in or time out is missing:';
        } elseif ($state === PayDay::UNRECORDED) {
            $notes[] = $record?->status === AttendanceStatus::OnLeave
                ? 'Attendance says on leave, but there is no approved leave:'
                : 'No attendance recorded:';
        }

        if ($record?->overtime_status === OvertimeStatus::Pending) {
            $notes[] = 'Overtime is waiting for approval and is not paid yet:';
        }

        $worked = $late = $undertime = $overtime = $night = $overtimeNight = 0;

        if ($isComplete) {
            $worked = $record->worked_minutes;
            $late = $record->late_minutes;
            $undertime = $record->undertime_minutes;
            $overtime = $record->overtime_status === OvertimeStatus::Approved ? $record->overtime_minutes : 0;
            [$night, $overtimeNight, $endsAt] = self::nightMinutes($record);
            $overtimeNight = min($overtimeNight, $overtime);

            if ($endsAt > self::DAY && $this->holiday(CarbonImmutable::parse($date)->addDay()->toDateString())[0] !== $kind) {
                $notes[] = 'The shift runs past midnight, into or out of a holiday. All of it is paid as the day it started:';
            }
        } elseif ($state === PayDay::UNRECORDED && $this->unrecordedAs !== null) {
            $assumed = true;
            $state = $this->unrecordedAs === 'worked' ? PayDay::WORKED : PayDay::ABSENT;
            // A normal day, without overtime or night work.
            $worked = $state === PayDay::WORKED
                ? (int) Money::times((string) $minutes, Money::atLeastZero(bcsub('1', $onLeave, 2)))
                : 0;
        }

        return [new PayDay(
            $date, $state, $kind, $rest, $worked, $minutes, $late, $undertime, $overtime, $night, $overtimeNight, $paid, $unpaid,
            holidayPay: ! str_contains($kind, 'regular') || $this->hasHolidayPay($employee, $date, $daysPerYear),
            holiday: $holiday,
            leave: self::leaveName($entries),
            assumed: $assumed,
        ), $notes];
    }

    /**
     * A regular holiday without work is paid to those who were present or on
     * paid leave on the workday before it. Between two holidays in a row, work
     * on the first one is enough (DOLE handbook, chapter 2, sections E and F).
     *
     * @param  numeric-string  $daysPerYear
     */
    private function hasHolidayPay(Employee $employee, string $date, string $daysPerYear): bool
    {
        $day = CarbonImmutable::parse($date);

        for ($back = 1; $back <= self::LOOK_BACK; $back++) {
            $before = $day->subDays($back)->toDateString();

            if ($before < $employee->date_hired->toDateString()) {
                return false;
            }

            $record = $this->records[$employee->id][$before] ?? null;
            $kind = $this->holiday($before)[0];
            $isPresent = $record?->status === AttendanceStatus::Present;

            if ($kind !== 'ordinary' || $this->isRestDay($employee, $before, $daysPerYear) || $record?->status === AttendanceStatus::RestDay) {
                if ($isPresent && str_contains($kind, 'regular')) {
                    return true;
                }

                continue;
            }

            [$paid, $unpaid] = self::leaveShares($this->leave[$employee->id][$before] ?? []);

            return match (true) {
                Money::isPositive($paid), $isPresent => true,
                Money::isPositive($unpaid), $record?->status === AttendanceStatus::Absent => false,
                // Nothing recorded. An earlier period is closed, so give the
                // employee the benefit of the doubt.
                $before < $this->start => true,
                default => $this->unrecordedAs === 'worked',
            };
        }

        return true;
    }

    /**
     * Get the premium table's key for a date, with the names of the holidays.
     *
     * @return array{string, string|null}
     */
    private function holiday(string $date): array
    {
        $regular = $special = 0;
        $names = [];

        foreach ($this->holidays[$date] ?? [] as $holiday) {
            $regular += $holiday->type === HolidayType::Regular ? 1 : 0;
            $special += $holiday->type === HolidayType::SpecialNonWorking ? 1 : 0;

            if ($holiday->type->isNonWorking()) {
                $names[] = $holiday->name;
            }
        }

        return [
            match (true) {
                $regular >= 2 => 'double_regular',
                $regular === 1 => 'regular',
                $special >= 2 => 'double_special',
                $special === 1 => 'special',
                default => 'ordinary',
            },
            $names === [] ? null : implode(' and ', $names),
        ];
    }

    /**
     * @param  numeric-string  $daysPerYear
     */
    private function isRestDay(Employee $employee, string $date, string $daysPerYear): bool
    {
        $record = $this->records[$employee->id][$date] ?? null;

        if ($record?->shift_starts_at !== null) {
            return $record->is_rest_day;
        }

        $weekday = CarbonImmutable::parse($date)->dayOfWeekIso;
        $shift = ShiftPlanner::on($this->shifts->get($employee->id), $date);

        // Without a shift, the days per year tell how many rest days a week
        // the pay leaves out: two, one or none.
        return match (true) {
            $shift !== null => ! in_array($weekday, $shift->work_days),
            bccomp($daysPerYear, '365', 1) >= 0 => false,
            bccomp($daysPerYear, '262', 1) <= 0 => $weekday >= 6,
            default => $weekday === 7,
        };
    }

    /**
     * @param  list<LeaveEntry>  $entries
     * @return array{numeric-string, numeric-string} Paid and unpaid part of the day
     */
    private static function leaveShares(array $entries): array
    {
        $paid = $unpaid = '0';

        foreach ($entries as $entry) {
            $share = $entry['half_day'] === null ? '1' : '0.5';

            if ($entry['is_paid']) {
                $paid = Money::min(bcadd($paid, $share, 2), '1');
            } else {
                $unpaid = Money::min(bcadd($unpaid, $share, 2), '1');
            }
        }

        return [$paid, Money::min($unpaid, bcsub('1', $paid, 2))];
    }

    /**
     * @param  list<LeaveEntry>  $entries
     */
    private static function leaveName(array $entries): ?string
    {
        return $entries === [] ? null : implode(' and ', array_unique(array_column($entries, 'name')));
    }

    private static function paidMinutes(AttendanceRecord $record): int
    {
        $length = AttendanceCalculator::minutes((string) $record->shift_ends_at) - AttendanceCalculator::minutes((string) $record->shift_starts_at);

        return ($length <= 0 ? $length + self::DAY : $length) - ($record->shift_break_minutes ?? 0);
    }

    /**
     * Count the minutes between 10 PM and 6 AM.
     *
     * @return array{int, int, int} Without overtime, in overtime, and when the work ended
     */
    private static function nightMinutes(AttendanceRecord $record): array
    {
        $schedule = DaySchedule::recorded($record);
        [$in, $breakStart, $breakEnd, $out] = AttendanceCalculator::place(
            $schedule, $record->time_in, $record->break_out, $record->break_in, $record->time_out,
        );

        if ($in === null || $out === null) {
            return [0, 0, 0];
        }

        if ($schedule->hasShift() && ! $schedule->isDayOff()) {
            $start = AttendanceCalculator::minutes((string) $schedule->startsAt);
            $length = AttendanceCalculator::minutes((string) $schedule->endsAt) - $start;
            $end = $start + ($length <= 0 ? $length + self::DAY : $length);
            $from = max($in, $start);
            $to = min($out, $end);
            $overtimeFrom = max($end, $in);
        } else {
            $from = $in;
            $to = $overtimeFrom = $out - $record->overtime_minutes;
        }

        $night = self::nightBetween($from, $to);

        if ($breakStart !== null && $breakEnd !== null) {
            $night -= self::nightBetween(max($breakStart, $from), min($breakEnd, $to));
        }

        return [min(max($night, 0), $record->worked_minutes), self::nightBetween($overtimeFrom, $out), $out];
    }

    private static function nightBetween(int $from, int $to): int
    {
        $rules = StatutoryRates::on(null)->premiums();
        $minutes = 0;

        // The nights that start the day before, on the day and the day after.
        foreach ([-1, 0, 1] as $day) {
            $starts = $day * self::DAY + $rules['night_starts'];
            $ends = ($day + 1) * self::DAY + $rules['night_ends'];
            $minutes += max(0, min($to, $ends) - max($from, $starts));
        }

        return $minutes;
    }
}
