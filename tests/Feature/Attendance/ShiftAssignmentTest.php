<?php

namespace Tests\Feature\Attendance;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class ShiftAssignmentTest extends AttendanceTestCase
{
    public function test_the_list_flags_people_without_a_shift(): void
    {
        $this->onShift(['last_name' => 'A']);
        $this->employee(['last_name' => 'B']);
        $this->employee(['status' => EmployeeStatus::Terminated, 'end_date' => '2026-12-01']);

        $this->get(route('attendance.shifts.index'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('attendance/shifts', false)->has('employees.data', 2)
                ->where('employees.data.0.assignments.0.shift.name', 'Day shift')->has('employees.data.1.assignments', 0)
                ->where('counts', ['all' => 2, 'unassigned' => 1]),
        );
        $this->get(route('attendance.shifts.index', ['shift' => 'none']))
            ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.name', fn (string $name) => str_starts_with($name, 'B')));
        $this->get(route('attendance.shifts.index', ['shift' => $this->shift->id]))
            ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1));
    }

    public function test_a_new_shift_ends_the_old_one_without_overlap(): void
    {
        $employee = $this->onShift();
        $night = $this->night();

        $this->assign(['employee_ids' => [$employee->id], 'work_shift_id' => $night->id, 'starts_on' => '2026-12-16'])->assertSessionHasNoErrors();
        $this->assertSame([['Day shift', '2026-01-01', '2026-12-15'], ['Night', '2026-12-16', null]], $this->assignmentsOf($employee));

        // Two weeks in the middle, across the new year.
        $this->assign(['employee_ids' => [$employee->id], 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->assertSame([
            ['Day shift', '2026-01-01', '2026-12-15'], ['Night', '2026-12-16', '2026-12-19'],
            ['Day shift', '2026-12-20', '2027-01-02'], ['Night', '2027-01-03', null],
        ], $this->assignmentsOf($employee));

        // Replaces everything from the same day on.
        $this->assign(['employee_ids' => [$employee->id], 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertSame([['Day shift', '2026-01-01', null]], $this->assignmentsOf($employee));
    }

    public function test_bulk_assignment_by_department_missing_shift_and_everyone(): void
    {
        [$department] = $this->job();
        $inside = $this->employee(['department_id' => $department->id]);
        $outside = $this->onShift();
        $gone = $this->employee(['department_id' => $department->id, 'status' => EmployeeStatus::Resigned, 'end_date' => '2026-12-01']);
        $night = $this->night();

        $this->assign(['target' => 'department', 'department_id' => $department->id])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->assignmentsOf($inside));
        $this->assertCount(0, $this->assignmentsOf($gone));

        $this->assign(['target' => 'unassigned', 'work_shift_id' => $night->id])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('shift_assignments', ['work_shift_id' => $night->id]);

        $this->assign(['target' => 'all', 'work_shift_id' => $night->id])->assertSessionHasNoErrors();
        $this->assertSame('Night', $this->assignmentsOf($outside)[1][0]);
        $this->assertCount(0, $this->assignmentsOf($gone));
    }

    public function test_bad_input_and_other_companies_are_refused(): void
    {
        $mine = $this->employee();
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);
        $theirShift = WorkShift::factory()->create(['company_id' => $this->otherCompany->id]);
        $inactive = WorkShift::factory()->create(['company_id' => $this->company->id, 'is_active' => false]);

        $this->assign(['employee_ids' => [$mine->id], 'work_shift_id' => $theirShift->id])->assertSessionHasErrors('work_shift_id');
        $this->assign(['employee_ids' => [$mine->id], 'work_shift_id' => $inactive->id])->assertSessionHasErrors('work_shift_id');
        $this->assign(['employee_ids' => [$mine->id], 'ends_on' => '2026-12-01'])->assertSessionHasErrors('ends_on');
        $this->assign(['employee_ids' => []])->assertSessionHasErrors('employee_ids');
        $this->assign(['target' => 'department'])->assertSessionHasErrors('department_id');
        $this->assign(['employee_ids' => [$theirs->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, ShiftAssignment::query()->count());
    }

    private function night(): WorkShift
    {
        return WorkShift::factory()->create(['company_id' => $this->company->id, 'name' => 'Night', 'starts_at' => '22:00', 'ends_at' => '06:00']);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function assign(array $values): TestResponse
    {
        return $this->post(route('attendance.shifts.store'), [
            'target' => 'selected', 'work_shift_id' => $this->shift->id, 'starts_on' => '2026-12-16', ...$values,
        ]);
    }
}
