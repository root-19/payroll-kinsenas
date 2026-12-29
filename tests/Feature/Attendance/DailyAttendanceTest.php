<?php

namespace Tests\Feature\Attendance;

use App\Enums\EmployeeStatus;
use App\Enums\HolidayType;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

class DailyAttendanceTest extends AttendanceTestCase
{
    public function test_only_the_owner_can_open_it(): void
    {
        $this->actingAs(User::factory()->create())->get(route('attendance.daily.show'))->assertRedirect();
        auth()->logout();
        $this->get(route('attendance.daily.show'))->assertRedirect(route('login'));
    }

    public function test_rows_are_suggested_but_not_recorded(): void
    {
        $employee = $this->onShift(['tin' => '123456789012']);
        $this->employee(['status' => EmployeeStatus::Resigned, 'end_date' => '2026-12-01']);

        $response = $this->get(route('attendance.daily.show', ['date' => self::MONDAY]))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('attendance/daily', false)->where('date', self::MONDAY)->has('rows', 1)
                ->where('rows.0.id', $employee->id)->where('rows.0.record', null)
                ->where('rows.0.schedule.shift.name', 'Day shift')
                ->where('rows.0.suggestion', ['status' => 'present', 'time_in' => '08:00', 'time_out' => '17:00']),
        );

        $this->assertDatabaseCount('attendance_records', 0);
        $response->assertDontSee('123456789012')->assertDontSee('basic_pay');
    }

    public function test_it_suggests_only_what_the_day_and_schedule_say(): void
    {
        $this->onShift(['last_name' => 'A']);
        $this->employee(['last_name' => 'B']);
        $this->onShift(['last_name' => 'C', 'status' => EmployeeStatus::OnLeave]);
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-12-08', 'name' => 'Immaculate Conception']);
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-12-09', 'type' => HolidayType::SpecialWorking]);

        $suggestions = fn (string $date) => array_map(
            fn (array $row) => $row['suggestion']['status'] ?? null,
            $this->get(route('attendance.daily.show', ['date' => $date]))->inertiaProps('rows'),
        );

        $this->assertSame(['present', null, 'on_leave'], $suggestions('2026-12-18'));
        $this->assertSame(['holiday', null, 'holiday'], array_replace($suggestions('2026-12-08'), [1 => null]));
        $this->assertSame(['present', null, 'present'], $suggestions('2026-12-09'));
        $this->assertSame(['rest_day', null, 'rest_day'], $suggestions('2026-12-13'));
    }

    public function test_a_running_shift_has_no_time_out_yet(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 03:00:00', 'UTC'));
        $this->onShift();

        $this->get(route('attendance.daily.show'))->assertInertia(fn (Assert $page) => $page
            ->where('date', '2026-12-18')->where('rows.0.suggestion.time_in', '08:00')->where('rows.0.suggestion.time_out', null));
    }

    public function test_a_future_or_broken_date_shows_today(): void
    {
        foreach (['2026-12-19', 'nope', '2026-02-30'] as $date) {
            $this->get(route('attendance.daily.show', ['date' => $date]))->assertInertia(fn (Assert $page) => $page->where('date', '2026-12-18'));
        }
    }

    public function test_saving_works_out_the_minutes_and_keeps_the_schedule(): void
    {
        $employee = $this->onShift();

        $this->record(self::MONDAY, [$employee->id => $this->present('08:20', '18:30', remarks: 'Traffic')])
            ->assertSessionHasNoErrors()->assertRedirect(route('attendance.daily.show'));

        $record = $this->recordOf($employee);
        $this->assertSame([20, 0, 90, 460], [$record->late_minutes, $record->undertime_minutes, $record->overtime_minutes, $record->worked_minutes]);
        $this->assertSame(OvertimeStatus::Pending, $record->overtime_status);
        $this->assertSame('Traffic', $record->remarks);
        $this->assertSame($this->company->id, $record->company_id);

        $this->shift->update(['starts_at' => '09:00', 'ends_at' => '18:00']);

        // Correcting the day keeps the shift it was recorded with.
        $this->record(self::MONDAY, [$employee->id => $this->present('08:20', '17:00')])->assertSessionHasNoErrors();
        $this->assertSame(20, $this->recordOf($employee)->late_minutes);
        $this->assertNull($this->recordOf($employee)->overtime_status);
        $this->get(route('attendance.daily.show', ['date' => self::MONDAY]))->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.schedule.shift.starts_at', '08:00')->where('rows.0.new_schedule.shift.starts_at', '09:00'));

        $this->record(self::MONDAY, [$employee->id => $this->present('08:20', '17:00', use_new_schedule: true)])->assertSessionHasNoErrors();
        $this->assertSame([0, 60], [$this->recordOf($employee)->late_minutes, $this->recordOf($employee)->undertime_minutes]);
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_an_overnight_shift_belongs_to_the_day_it_starts(): void
    {
        $night = WorkShift::factory()->create(['company_id' => $this->company->id, 'starts_at' => '22:00', 'ends_at' => '06:00']);
        $employee = $this->onShift(shift: $night);

        $this->record('2026-12-17', [$employee->id => $this->present('22:30', '07:00')])->assertSessionHasNoErrors();
        $record = $this->recordOf($employee, '2026-12-17');
        $this->assertSame([30, 60], [$record->late_minutes, $record->overtime_minutes]);

        // It starts at 10 PM tonight, which has not come.
        $this->record('2026-12-18', [$employee->id => $this->present('22:00', null)])->assertSessionHasErrors("rows.{$employee->id}.time_in");
    }

    public function test_many_rows_are_saved_at_once_with_quick_marks(): void
    {
        $people = collect(range(1, 4))->map(fn () => $this->onShift());

        $this->record(self::MONDAY, [
            $people[0]->id => $this->present(),
            $people[1]->id => ['status' => 'absent', 'time_in' => '08:00'],
            $people[2]->id => ['status' => 'on_leave'],
            $people[3]->id => ['status' => 'rest_day'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            ['present', 'absent', 'on_leave', 'rest_day'],
            $people->map(fn (Employee $employee) => $this->recordOf($employee)->status->value)->all(),
        );
        $this->assertNull($this->recordOf($people[1])->time_in);

        $this->record(self::MONDAY, [$people[1]->id => ['status' => null]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('attendance_records', 3);
    }

    public function test_one_mistake_saves_nothing(): void
    {
        [$good, $bad] = [$this->onShift(), $this->onShift()];

        foreach ([
            [$this->present(null, null), 'time_in'],
            [$this->present('08:00', '07:00'), 'time_out'],
            [$this->present('25:00'), 'time_in'],
            [$this->present('08:00', '17:00', break_out: '12:00'), 'break_in'],
            [$this->present('08:00', null, break_out: '12:00', break_in: '13:00'), 'time_out'],
            [$this->present(remarks: str_repeat('a', 256)), 'remarks'],
            [['status' => 'sleeping'], 'status'],
        ] as [$row, $field]) {
            $this->record(self::MONDAY, [$good->id => $this->present(), $bad->id => $row])
                ->assertSessionHasErrors("rows.{$bad->id}.{$field}");
        }

        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_dates_outside_the_employment_are_refused(): void
    {
        $new = $this->onShift(['date_hired' => '2026-12-15']);
        $left = $this->onShift(['status' => EmployeeStatus::Resigned, 'end_date' => '2026-12-10']);

        $this->record('2026-12-19', [$new->id => $this->present()])->assertSessionHasErrors('date');
        $this->record(self::MONDAY, [$new->id => $this->present()])->assertSessionHasErrors("rows.{$new->id}.status");
        $this->record('2026-12-11', [$left->id => $this->present()])->assertSessionHasErrors("rows.{$left->id}.status");
        $this->record('2026-12-10', [$left->id => $this->present()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_times_that_have_not_come_are_refused(): void
    {
        $employee = $this->onShift();

        $this->record('2026-12-18', [$employee->id => $this->present('08:00', '19:00')])->assertSessionHasErrors("rows.{$employee->id}.time_out");
        $this->record('2026-12-18', [$employee->id => $this->present('08:00', '17:30')])->assertSessionHasNoErrors();
    }

    public function test_rest_day_and_holiday_work_has_no_late(): void
    {
        $employee = $this->onShift();
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-12-13', 'name' => 'Founding Day']);

        $this->record('2026-12-13', [$employee->id => $this->present('10:00', '20:00')])->assertSessionHasNoErrors();
        $record = $this->recordOf($employee, '2026-12-13');

        $this->assertTrue($record->is_rest_day);
        $this->assertSame([HolidayType::Regular, 'Founding Day'], [$record->holiday_type, $record->holiday_name]);
        $this->assertSame([480, 0, 0, 60], [$record->worked_minutes, $record->late_minutes, $record->undertime_minutes, $record->overtime_minutes]);
    }

    public function test_other_companies_cannot_be_read_or_changed(): void
    {
        $mine = $this->onShift();
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);
        Holiday::factory()->create(['company_id' => $this->otherCompany->id, 'date' => self::MONDAY]);

        $this->record(self::MONDAY, [$theirs->id => $this->present()])->assertSessionHasErrors("rows.{$theirs->id}.status");
        $this->put(route('attendance.daily.update'), [
            'date' => self::MONDAY, 'company_id' => $this->otherCompany->id, 'rows' => [$mine->id => $this->present()],
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->company->id, AttendanceRecord::query()->sole()->company_id);
        $this->get(route('attendance.daily.show', ['date' => self::MONDAY]))
            ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('holiday', null));
    }

    public function test_approved_leave_is_suggested_and_half_days_lower_undertime(): void
    {
        [$whole, $half, $pending] = [$this->onShift(['last_name' => 'A']), $this->onShift(['last_name' => 'B']), $this->onShift(['last_name' => 'C'])];
        $this->leave($whole);
        $this->leave($half, halfDay: 'afternoon');
        $this->leave($pending, LeaveStatus::Pending);

        $this->get(route('attendance.daily.show', ['date' => self::MONDAY]))->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.suggestion.status', 'on_leave')->where('rows.0.schedule.leave', 'Vacation')
            ->where('rows.1.suggestion', null)->where('rows.1.schedule.is_half_day_leave', true)
            ->where('rows.2.suggestion.status', 'present')->where('rows.2.schedule.leave', null));
        $this->assertDatabaseCount('attendance_records', 0);

        $this->record(self::MONDAY, [$half->id => $this->present('08:00', '12:00')])->assertSessionHasNoErrors();
        $this->assertSame([240, 0], [$this->recordOf($half)->worked_minutes, $this->recordOf($half)->undertime_minutes]);
    }

    private function leave(Employee $employee, LeaveStatus $status = LeaveStatus::Approved, ?string $halfDay = null): void
    {
        $type = LeaveType::query()->where('company_id', $this->company->id)->where('name', 'Vacation')->first()
            ?? LeaveType::factory()->create(['company_id' => $this->company->id, 'name' => 'Vacation']);
        $days = $halfDay === null ? '1.00' : '0.50';
        $request = (new LeaveRequest)->forceFill([
            'company_id' => $this->company->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'status' => $status,
            'start_date' => self::MONDAY, 'end_date' => self::MONDAY, 'half_day' => $halfDay, 'days' => $days, 'is_paid' => true,
        ]);
        $request->save();
        $request->requestDays()->create(['date' => self::MONDAY, 'days' => $days]);
    }
}
