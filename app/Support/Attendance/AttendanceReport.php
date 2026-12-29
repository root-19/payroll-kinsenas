<?php

namespace App\Support\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\HolidayType;
use App\Enums\OvertimeStatus;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Support\PayPeriods;
use App\Support\Reports\ReportColumn;
use App\Support\Reports\ReportTable;
use App\Support\SafeSpreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Attendance of a period, per employee and per day. All times are minutes.
 */
final readonly class AttendanceReport
{
    /**
     * @param  Collection<string, Holiday>  $holidays  By date
     */
    private function __construct(
        private Company $company,
        public string $start,
        public string $end,
        private Collection $holidays,
    ) {}

    public static function for(Company $company, string $start, string $end): self
    {
        return new self($company, $start, $end, DailySheet::holidays($company, $start, $end));
    }

    /**
     * Get the totals of each employee, by employee ID.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, int>>
     */
    public function totals(Collection $employees): array
    {
        $totals = [];

        foreach ($this->days($employees) as $id => $days) {
            $totals[$id] = self::sum($days);
        }

        return $totals;
    }

    /**
     * Get the recorded days of each employee, and the past workdays that have
     * not been recorded, by employee ID.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, list<array{date: string, schedule: DaySchedule, record: AttendanceRecord|null}>>
     */
    public function days(Collection $employees): array
    {
        $ids = $employees->map(fn (Employee $employee) => $employee->id);
        $shifts = ShiftPlanner::during($this->company, $ids, $this->start, $this->end);
        $leave = ApprovedLeave::during($this->company, $ids, $this->start, $this->end);
        $records = AttendanceRecord::query()
            ->where('company_id', $this->company->id)
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$this->start, $this->end])
            ->get()
            ->groupBy('employee_id');
        // Today is still going on, so nothing is missing yet.
        $yesterday = PayPeriods::today()->subDay()->toDateString();
        $result = [];

        foreach ($employees as $employee) {
            $recorded = $records->get($employee->id)?->keyBy('work_date');
            $firstDay = $employee->date_hired->toDateString();
            $lastDay = $employee->status->hasLeft() ? $employee->end_date?->toDateString() ?? $yesterday : $yesterday;
            $days = [];

            for ($day = CarbonImmutable::parse($this->start); ($date = $day->toDateString()) <= $this->end; $day = $day->addDay()) {
                $record = $recorded?->get($date);

                if ($record !== null) {
                    $days[] = ['date' => $date, 'schedule' => DaySchedule::recorded($record), 'record' => $record];

                    continue;
                }

                $plan = DaySchedule::plan(
                    $date, ShiftPlanner::on($shifts->get($employee->id), $date), $this->holidays->get($date),
                    $leave->name($employee->id, $date), $leave->isHalfDay($employee->id, $date),
                );

                if ($date >= $firstDay && $date <= min($lastDay, $yesterday) && $plan->hasShift() && ! $plan->isDayOff()) {
                    $days[] = ['date' => $date, 'schedule' => $plan, 'record' => null];
                }
            }

            $result[$employee->id] = $days;
        }

        return $result;
    }

    /**
     * Add up days. Rest day and holiday hours are part of the hours worked;
     * approved overtime is apart from all of them.
     *
     * @param  list<array{date: string, schedule: DaySchedule, record: AttendanceRecord|null}>  $days
     * @return array<string, int>
     */
    public static function sum(array $days): array
    {
        $total = array_fill_keys([
            'days_present', 'days_absent', 'days_on_leave', 'half_days_on_leave', 'times_late', 'late', 'undertime', 'worked', 'overtime',
            'overtime_pending', 'rest_day', 'regular_holiday', 'special_day', 'regular_holiday_rest_day',
            'special_day_rest_day', 'days_missing', 'days_incomplete',
        ], 0);

        foreach ($days as ['schedule' => $schedule, 'record' => $record]) {
            if ($record === null) {
                $total['days_missing']++;

                continue;
            }

            $total['days_present'] += (int) ($record->status === AttendanceStatus::Present);
            $total['days_absent'] += (int) ($record->status === AttendanceStatus::Absent);
            $total['days_on_leave'] += (int) ($record->status === AttendanceStatus::OnLeave);
            $total['half_days_on_leave'] += (int) ($record->status === AttendanceStatus::Present && $record->is_half_day_leave);
            $total['times_late'] += (int) ($record->late_minutes > 0);
            $total['late'] += $record->late_minutes;
            $total['undertime'] += $record->undertime_minutes;
            $total['worked'] += $record->worked_minutes;
            $total['overtime'] += $record->overtime_status === OvertimeStatus::Approved ? $record->overtime_minutes : 0;
            $total['overtime_pending'] += $record->overtime_status === OvertimeStatus::Pending ? $record->overtime_minutes : 0;
            $total['days_incomplete'] += (int) $record->isIncomplete();

            $kind = match ($schedule->holidayType) {
                HolidayType::Regular => $schedule->isRestDay ? 'regular_holiday_rest_day' : 'regular_holiday',
                HolidayType::SpecialNonWorking => $schedule->isRestDay ? 'special_day_rest_day' : 'special_day',
                default => $schedule->isRestDay ? 'rest_day' : null,
            };

            if ($kind !== null) {
                $total[$kind] += $record->worked_minutes;
            }
        }

        return $total;
    }

    /**
     * Write the totals, or every day, to a file.
     *
     * @param  iterable<Employee>  $employees  With their department and position
     */
    public function export(string $path, string $format, iterable $employees, bool $daily): void
    {
        $headings = $daily
            ? ['Employee ID', 'Name', 'Department', 'Date', 'Status', 'Shift', 'Shift Start', 'Shift End', 'Time In', 'Break Out', 'Break In', 'Time Out',
                'Worked (min)', 'Break (min)', 'Late (min)', 'Undertime (min)', 'Overtime (min)', 'Overtime Status', 'Rest Day', 'Holiday', 'Holiday Type', 'Leave', 'Remarks']
            : ['Employee ID', 'Name', 'Department', 'From', 'To', 'Days Present', 'Days Absent', 'Days On Leave', 'Half Days On Leave', 'Times Late', 'Late (min)', 'Undertime (min)',
                'Worked (min)', 'Approved Overtime (min)', 'Pending Overtime (min)', 'Rest Day (min)', 'Regular Holiday (min)', 'Special Day (min)',
                'Regular Holiday on Rest Day (min)', 'Special Day on Rest Day (min)', 'Workdays Not Recorded', 'Days With a Missing Time'];

        SafeSpreadsheet::write($path, $format, $daily ? 'Daily attendance' : 'Attendance', $headings, $this->exportRows($employees, $daily));
    }

    /**
     * Get the totals, or every day, as a table that fits on paper.
     *
     * @param  Collection<int, Employee>  $employees  With their department
     */
    public function table(Collection $employees, bool $daily): ReportTable
    {
        $rows = [];

        foreach ($employees->chunk(200) as $chunk) {
            $days = $this->days($chunk->values());

            foreach ($chunk as $employee) {
                $person = [
                    'name' => $employee->listName(),
                    'employee_number' => $employee->employee_number,
                    'department' => $employee->department?->name,
                ];

                if (! $daily) {
                    $total = self::sum($days[$employee->id]);
                    $rows[] = [
                        ...$person, ...$total,
                        'leave' => $total['days_on_leave'] + $total['half_days_on_leave'] / 2,
                        'holiday' => $total['regular_holiday'] + $total['special_day'] + $total['regular_holiday_rest_day'] + $total['special_day_rest_day'],
                        'to_complete' => $total['days_missing'] + $total['days_incomplete'],
                    ];

                    continue;
                }

                foreach ($days[$employee->id] as ['date' => $date, 'schedule' => $schedule, 'record' => $record]) {
                    $rows[] = [
                        ...$person,
                        'date' => $date,
                        'status' => $record?->status->label() ?? 'Not recorded',
                        'time_in' => $record?->time_in,
                        'time_out' => $record?->time_out,
                        'worked' => $record?->worked_minutes,
                        'late' => $record?->late_minutes,
                        'undertime' => $record?->undertime_minutes,
                        'overtime' => $record?->overtime_status === OvertimeStatus::Approved ? $record->overtime_minutes : 0,
                        'day' => implode(', ', array_filter([$schedule->isRestDay ? 'Rest day' : null, $schedule->holidayName, $schedule->leaveName])),
                    ];
                }
            }
        }

        $person = [
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID'),
        ];

        if ($daily) {
            return new ReportTable([
                ...$person,
                new ReportColumn('date', 'Date', 'date'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('time_in', 'Time in', width: 0.7),
                new ReportColumn('time_out', 'Time out', width: 0.7),
                new ReportColumn('worked', 'Worked', 'minutes', total: true, width: 0.8),
                new ReportColumn('late', 'Late', 'minutes', total: true, width: 0.7),
                new ReportColumn('undertime', 'Undertime', 'minutes', total: true, width: 0.8),
                new ReportColumn('overtime', 'Approved overtime', 'minutes', total: true, width: 0.8),
                new ReportColumn('day', 'Rest day, holiday or leave', width: 1.6),
            ], $rows, 'Hours are shown as hours:minutes.');
        }

        return new ReportTable([
            ...$person,
            new ReportColumn('department', 'Department', width: 1.3),
            new ReportColumn('days_present', 'Present', 'count', total: true, width: 0.7),
            new ReportColumn('days_absent', 'Absent', 'count', total: true, width: 0.7),
            new ReportColumn('leave', 'On leave', 'days', total: true, width: 0.7),
            new ReportColumn('late', 'Late', 'minutes', total: true, width: 0.7),
            new ReportColumn('undertime', 'Undertime', 'minutes', total: true, width: 0.9),
            new ReportColumn('worked', 'Worked', 'minutes', total: true, width: 0.8),
            new ReportColumn('overtime', 'Approved overtime', 'minutes', total: true, width: 0.9),
            new ReportColumn('rest_day', 'Rest day', 'minutes', total: true, width: 0.8),
            new ReportColumn('holiday', 'Holiday', 'minutes', total: true, width: 0.8),
            new ReportColumn('to_complete', 'Days to complete', 'count', total: true, width: 0.8),
        ], $rows, 'Days are counted; hours are shown as hours:minutes. Days to complete are past workdays without a record or with a missing time.');
    }

    /**
     * @param  iterable<Employee>  $employees
     * @return iterable<list<string|int|null>>
     */
    private function exportRows(iterable $employees, bool $daily): iterable
    {
        foreach (collect($employees)->chunk(200) as $chunk) {
            $days = $this->days($chunk->values());

            foreach ($chunk as $employee) {
                $person = [$employee->employee_number, $employee->listName(), $employee->department?->name];

                if (! $daily) {
                    yield [...$person, $this->start, $this->end, ...array_values(self::sum($days[$employee->id]))];

                    continue;
                }

                foreach ($days[$employee->id] as ['date' => $date, 'schedule' => $schedule, 'record' => $record]) {
                    yield [
                        ...$person, $date, $record?->status->label() ?? 'Not recorded',
                        $schedule->shiftName, $schedule->startsAt, $schedule->endsAt,
                        $record?->time_in, $record?->break_out, $record?->break_in, $record?->time_out,
                        $record?->worked_minutes, $record?->break_minutes, $record?->late_minutes, $record?->undertime_minutes,
                        $record?->overtime_minutes, $record?->overtime_status?->label(),
                        $schedule->isRestDay ? 'Yes' : null, $schedule->holidayName, $schedule->holidayType?->label(),
                        $schedule->leaveName === null ? null : $schedule->leaveName.($schedule->isHalfDayLeave ? ' (half day)' : ''), $record?->remarks,
                    ];
                }
            }
        }
    }
}
