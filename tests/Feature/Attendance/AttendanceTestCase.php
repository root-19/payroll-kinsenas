<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\ShiftPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Employees\EmployeeTestCase;

abstract class AttendanceTestCase extends EmployeeTestCase
{
    protected const string MONDAY = '2026-12-14';

    protected WorkShift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        // Friday 18 December 2026, 6:00 PM in Manila.
        $this->travelTo(CarbonImmutable::parse('2026-12-18 10:00:00', 'UTC'));
        $this->shift = WorkShift::factory()->create(['company_id' => $this->company->id, 'name' => 'Day shift']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function onShift(array $attributes = [], ?WorkShift $shift = null, string $from = '2026-01-01'): Employee
    {
        $employee = $this->employee($attributes);
        ShiftPlanner::assign($this->company, [$employee->id], $shift ?? $this->shift, $from);

        return $employee;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return TestResponse<Response>
     */
    protected function record(string $date, array $rows): TestResponse
    {
        return $this->from(route('attendance.daily.show'))->put(route('attendance.daily.update'), ['date' => $date, 'rows' => $rows]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(?string $in = '08:00', ?string $out = '17:00', mixed ...$more): array
    {
        return ['status' => 'present', 'time_in' => $in, 'time_out' => $out, ...$more];
    }

    protected function recordOf(Employee $employee, string $date = self::MONDAY): AttendanceRecord
    {
        return AttendanceRecord::query()->where('employee_id', $employee->id)->where('work_date', $date)->firstOrFail();
    }

    /**
     * @return list<array{string, string, string|null}> Shift, first day, last day
     */
    protected function assignmentsOf(Employee $employee): array
    {
        return ShiftAssignment::query()->where('employee_id', $employee->id)->with('workShift')->orderBy('starts_on')->get()
            ->map(fn (ShiftAssignment $item) => [$item->workShift->name, $item->starts_on, $item->ends_on])->values()->all();
    }
}
