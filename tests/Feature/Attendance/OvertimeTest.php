<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Support\Attendance\DaySchedule;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class OvertimeTest extends AttendanceTestCase
{
    public function test_overtime_is_decided_one_by_one_or_in_bulk(): void
    {
        [$one, $two, $three] = [$this->onShift(), $this->onShift(), $this->onShift()];
        $this->record(self::MONDAY, [
            $one->id => $this->present('08:00', '19:00'), $two->id => $this->present('08:00', '18:00'), $three->id => $this->present(),
        ]);

        $this->get(route('attendance.overtime.index'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('attendance/overtime', false)->has('overtime.data', 2)->where('filters.status', 'pending'),
        );

        $this->decide('approved', $one, $two)->assertRedirect();
        $this->assertSame(['approved', 'approved'], [$this->overtimeStatus($one), $this->overtimeStatus($two)]);
        $this->decide('declined', $two)->assertRedirect();
        $this->assertSame('declined', $this->overtimeStatus($two));

        $this->get(route('attendance.overtime.index'))->assertInertia(fn (Assert $page) => $page->has('overtime.data', 0)->where('hasOvertime', true));
        $this->get(route('attendance.overtime.index', ['status' => 'any', 'search' => $one->last_name.' '.$one->first_name]))
            ->assertInertia(fn (Assert $page) => $page->where('overtime.data.0.employee_id', $one->id));
    }

    public function test_changed_overtime_needs_a_new_decision(): void
    {
        $employee = $this->onShift();
        $this->record(self::MONDAY, [$employee->id => $this->present('08:00', '19:00')]);
        $this->decide('approved', $employee);

        $this->record(self::MONDAY, [$employee->id => $this->present('08:00', '19:00', remarks: 'Inventory')]);
        $this->assertSame('approved', $this->overtimeStatus($employee));

        $this->record(self::MONDAY, [$employee->id => $this->present('08:00', '20:00')]);
        $this->assertSame('pending', $this->overtimeStatus($employee));
    }

    public function test_days_without_overtime_and_other_companies_are_not_found(): void
    {
        $employee = $this->onShift();
        $this->record(self::MONDAY, [$employee->id => $this->present()]);
        $this->decide('approved', $employee)->assertNotFound();

        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);
        (new AttendanceRecord)->fill(['company_id' => $this->otherCompany->id, 'employee_id' => $theirs->id, 'work_date' => self::MONDAY])
            ->enter(new DaySchedule(startsAt: '08:00', endsAt: '17:00', breakMinutes: 60), $this->present('08:00', '19:00'))->save();
        $this->decide('approved', $theirs)->assertNotFound();
        $this->assertSame('pending', $this->overtimeStatus($theirs));
        $this->get(route('attendance.overtime.index'))->assertInertia(fn (Assert $page) => $page->has('overtime.data', 0)->where('hasOvertime', false));

        $this->patch(route('attendance.overtime.update'), ['decision' => 'maybe', 'ids' => []])->assertSessionHasErrors(['decision', 'ids']);
    }

    private function overtimeStatus(Employee $employee): ?string
    {
        return $this->recordOf($employee)->overtime_status?->value;
    }

    private function decide(string $decision, Employee ...$employees): TestResponse
    {
        return $this->patch(route('attendance.overtime.update'), [
            'decision' => $decision, 'ids' => array_map(fn (Employee $employee) => $this->recordOf($employee)->id, $employees),
        ]);
    }
}
