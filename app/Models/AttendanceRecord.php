<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\AttendanceStatus;
use App\Enums\HolidayType;
use App\Enums\OvertimeStatus;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DaySchedule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What was recorded for one employee on one day.
 *
 * @property int $id
 * @property int $employee_id
 * @property string $work_date Y-m-d
 * @property AttendanceStatus $status
 * @property string|null $time_in HH:MM
 * @property string|null $break_out
 * @property string|null $break_in
 * @property string|null $time_out
 * @property string|null $remarks
 * @property int|null $work_shift_id
 * @property string|null $shift_name
 * @property string|null $shift_starts_at
 * @property string|null $shift_ends_at
 * @property int|null $shift_break_minutes
 * @property int|null $shift_grace_minutes
 * @property bool $is_rest_day
 * @property string|null $holiday_name
 * @property HolidayType|null $holiday_type
 * @property string|null $leave_name
 * @property bool $is_half_day_leave
 * @property int $worked_minutes
 * @property int $break_minutes
 * @property int $late_minutes
 * @property int $undertime_minutes
 * @property int $overtime_minutes
 * @property OvertimeStatus|null $overtime_status
 * @property Carbon|null $overtime_decided_at
 * @property-read Employee $employee
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['company_id', 'employee_id', 'work_date'])]
class AttendanceRecord extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'shift_break_minutes' => 'integer',
            'shift_grace_minutes' => 'integer',
            'is_rest_day' => 'boolean',
            'holiday_type' => HolidayType::class,
            'is_half_day_leave' => 'boolean',
            'worked_minutes' => 'integer',
            'break_minutes' => 'integer',
            'late_minutes' => 'integer',
            'undertime_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'overtime_status' => OvertimeStatus::class,
            'overtime_decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Determine if someone was marked present with a time missing.
     */
    public function isIncomplete(): bool
    {
        return $this->status === AttendanceStatus::Present && ($this->time_in === null || $this->time_out === null);
    }

    /**
     * Fill in what the user entered and work out the results. Overtime that
     * changes needs a new decision.
     *
     * @param  array{status: string, time_in?: string|null, break_out?: string|null, break_in?: string|null, time_out?: string|null, remarks?: string|null}  $entry
     */
    public function enter(DaySchedule $schedule, array $entry): static
    {
        $status = AttendanceStatus::from($entry['status']);
        $times = [];

        foreach (['time_in', 'break_out', 'break_in', 'time_out'] as $field) {
            // Only people who were present have times.
            $times[$field] = $status === AttendanceStatus::Present ? $entry[$field] ?? null : null;
        }

        $this->forceFill([
            'status' => $status,
            ...$times,
            'remarks' => $entry['remarks'] ?? null,
            ...$schedule->toColumns(),
            ...AttendanceCalculator::calculate(
                $schedule, $times['time_in'], $times['time_out'], $times['break_out'], $times['break_in'],
            )->toColumns(),
        ]);

        if ($status !== AttendanceStatus::Present) {
            $this->forceFill(['worked_minutes' => 0, 'break_minutes' => 0, 'late_minutes' => 0, 'undertime_minutes' => 0, 'overtime_minutes' => 0]);
        }

        if ($this->overtime_minutes === 0) {
            $this->forceFill(['overtime_status' => null, 'overtime_decided_at' => null]);
        } elseif ($this->overtime_status === null || $this->isDirty('overtime_minutes')) {
            $this->forceFill(['overtime_status' => OvertimeStatus::Pending, 'overtime_decided_at' => null]);
        }

        return $this;
    }
}
