<?php

namespace App\Support\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Everyone who worked for the company on one day, with their schedule and what
 * was recorded.
 */
final class DailySheet
{
    /**
     * @param  Collection<int, Employee>  $employees  By ID
     * @param  Collection<int, AttendanceRecord>  $records  By employee ID
     * @param  array<int, DaySchedule>  $plans  By employee ID
     */
    private function __construct(
        public readonly string $date,
        public readonly Collection $employees,
        public readonly Collection $records,
        private readonly array $plans,
    ) {}

    public static function for(Company $company, string $date): self
    {
        $employees = self::employedDuring($company, $date, $date)
            ->with(['department:id,name', 'position:id,title'])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'company_id', 'department_id', 'position_id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'suffix', 'photo_path', 'status'])
            ->keyBy('id')
            ->toBase();
        $ids = $employees->keys();
        $shifts = ShiftPlanner::during($company, $ids, $date);
        $holiday = self::holidays($company, $date, $date)->get($date);
        $leave = ApprovedLeave::during($company, $ids, $date, $date);

        return new self(
            $date,
            $employees,
            AttendanceRecord::query()
                ->where('company_id', $company->id)
                ->where('work_date', $date)
                ->whereIn('employee_id', $ids)
                ->get()
                ->keyBy('employee_id')
                ->toBase(),
            $ids->mapWithKeys(fn (int $id) => [
                $id => DaySchedule::plan(
                    $date, ShiftPlanner::on($shifts->get($id), $date), $holiday, $leave->name($id, $date), $leave->isHalfDay($id, $date),
                ),
            ])->all(),
        );
    }

    /**
     * Keep the employees who worked for the company at any time in a period.
     *
     * @return HasMany<Employee, Company>
     */
    public static function employedDuring(Company $company, string $start, string $end): HasMany
    {
        return $company->employees()
            ->where('date_hired', '<=', $end)
            ->where(fn ($query) => $query
                ->whereNotIn('status', [EmployeeStatus::Resigned, EmployeeStatus::Terminated])
                ->orWhere('end_date', '>=', $start));
    }

    /**
     * Get the holiday of each date. When two fall on one day, the one with the
     * higher pay counts.
     *
     * @return Collection<string, Holiday>
     */
    public static function holidays(Company $company, string $start, string $end): Collection
    {
        $order = ['regular' => 0, 'special_non_working' => 1, 'special_working' => 2];

        return $company->holidays()
            ->whereBetween('date', [$start, $end])
            ->orderBy('id')
            ->get()
            ->toBase()
            ->sortByDesc(fn (Holiday $holiday) => $order[$holiday->type->value])
            ->keyBy('date');
    }

    public function plan(int $employeeId): DaySchedule
    {
        return $this->plans[$employeeId];
    }

    /**
     * Get the schedule of one employee, without loading the rest.
     */
    public static function planFor(Employee $employee, string $date): DaySchedule
    {
        $company = $employee->company;
        $leave = ApprovedLeave::during($company, [$employee->id], $date, $date);

        return DaySchedule::plan(
            $date,
            ShiftPlanner::on(ShiftPlanner::during($company, [$employee->id], $date)->get($employee->id), $date),
            self::holidays($company, $date, $date)->get($date),
            $leave->name($employee->id, $date),
            $leave->isHalfDay($employee->id, $date),
        );
    }

    /**
     * Minutes since midnight of the sheet's date, on the clock of the
     * calculator. A later day has gone past 1440.
     */
    public static function minutesNow(string $date): int
    {
        $midnight = CarbonImmutable::parse($date, PayPeriods::TIMEZONE);

        return (int) floor($midnight->diffInMinutes(CarbonImmutable::now(PayPeriods::TIMEZONE)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $now = self::minutesNow($this->date);

        return array_values($this->employees->map(function (Employee $employee) use ($now): array {
            $plan = $this->plan($employee->id);
            $record = $this->records->get($employee->id);
            $recorded = $record === null ? null : DaySchedule::recorded($record);

            return [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->listName(),
                'photo_url' => $employee->photoUrl(),
                'department_id' => $employee->department_id,
                'position' => $employee->position?->title,
                'schedule' => ($recorded ?? $plan)->toArray(),
                // Set when the schedule changed after the day was recorded.
                'new_schedule' => $recorded === null || $recorded->matches($plan) ? null : $plan->toArray(),
                'record' => $record === null ? null : [
                    'status' => $record->status->value,
                    ...$record->only(['time_in', 'break_out', 'break_in', 'time_out', 'remarks']),
                    'overtime_minutes' => $record->overtime_minutes,
                    'overtime_status' => $record->overtime_status?->value,
                ],
                'suggestion' => $record === null ? self::suggest($employee, $plan, $now) : null,
            ];
        })->all());
    }

    /**
     * Fill in what the schedule says, as far as the day has gone. It is not
     * recorded until the user saves it.
     *
     * @return array{status: string, time_in: string|null, time_out: string|null}|null
     */
    private static function suggest(Employee $employee, DaySchedule $plan, int $now): ?array
    {
        $entry = fn (AttendanceStatus $status, ?string $in = null, ?string $out = null) => [
            'status' => $status->value, 'time_in' => $in, 'time_out' => $out,
        ];

        // The employee's own status says nothing about earlier days.
        $isMarkedOnLeave = $employee->status === EmployeeStatus::OnLeave && $now < 1440;

        if ($isMarkedOnLeave || ($plan->leaveName !== null && ! $plan->isHalfDayLeave)) {
            return $entry(AttendanceStatus::OnLeave);
        }

        if ($plan->isRestDay) {
            return $entry(AttendanceStatus::RestDay);
        }

        if ($plan->isDayOff()) {
            return $entry(AttendanceStatus::Holiday);
        }

        // On half-day leave, only the user knows which half was worked.
        if (! $plan->hasShift() || $plan->isHalfDayLeave || $employee->status === EmployeeStatus::Suspended) {
            return null;
        }

        [$start, , , $end] = AttendanceCalculator::place($plan, $plan->startsAt, null, null, $plan->endsAt);

        return $now < $start
            ? null
            : $entry(AttendanceStatus::Present, $plan->startsAt, $now >= $end ? $plan->endsAt : null);
    }
}
