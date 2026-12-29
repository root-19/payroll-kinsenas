<?php

namespace Tests\Feature\TimeClock;

use App\Models\AttendanceRecord;
use App\Models\ClockPunch;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\ShiftPlanner;

/**
 * How punches become attendance: first in, last out, and never over what the
 * owner typed.
 */
class PunchAttendanceTest extends TimeClockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->register($this->login, $this->phone);
    }

    private function onNights(string $starts = '22:00', string $ends = '06:00'): void
    {
        $shift = WorkShift::factory()->create([
            'company_id' => $this->company->id, 'name' => 'Night', 'starts_at' => $starts, 'ends_at' => $ends, 'work_days' => [1, 2, 3, 4, 5],
        ]);
        ShiftPlanner::assign($this->company, [$this->ana->id], $shift, '2026-01-01');
    }

    private function type(?string $in, ?string $out, string $date = self::MONDAY, string $status = 'present'): void
    {
        $this->actingAs($this->user);
        $this->record($date, [$this->ana->id => ['status' => $status, 'time_in' => $in, 'time_out' => $out]])->assertSessionHasNoErrors();
    }

    public function test_first_in_and_last_out_count(): void
    {
        $this->at('2026-12-14 08:20')->punch('in');
        $this->at('2026-12-14 12:00')->punch('out');
        $this->at('2026-12-14 13:00')->punch('in')->assertJson(['message' => 'You had already timed in. Your first time in counts.']);
        $this->assertFalse($this->last()->is_flagged);
        $this->at('2026-12-14 17:30')->punch('out')->assertJson(['message' => null]);
        $this->assertSame(['08:20', '17:30'], $this->times('2026-12-14'));

        $record = $this->recordOf($this->ana);
        $this->assertSame([20, 30, 'pending'], [$record->late_minutes, $record->overtime_minutes, $record->overtime_status?->value]);

        // Correcting the end shortly after.
        $this->at('2026-12-14 18:15')->punch('out');
        $this->assertSame(['08:20', '18:15'], $this->times('2026-12-14'));
        $this->assertSame(5, ClockPunch::query()->count());
    }

    public function test_a_double_tap_is_one_punch(): void
    {
        $this->at('2026-12-14 08:00')->punch('in')->assertJson(['isRepeat' => false]);
        $this->travel(20)->seconds();
        $this->punch('in')->assertOk()->assertJson(['isRepeat' => true, 'time' => '08:00']);
        $this->assertSame(1, ClockPunch::query()->count());

        // In and out within the same minute would read as a whole day.
        $this->punch('out')->assertOk();
        $this->assertSame(['08:00', null], $this->times('2026-12-14'));
        $this->assertSame('unclear', $this->last()->note?->value);
    }

    public function test_a_night_shift_belongs_to_the_day_it_starts(): void
    {
        $this->onNights();
        $this->at('2026-12-14 21:50')->punch('in');
        $this->at('2026-12-15 06:10')->punch('out');
        $this->assertSame(['21:50', '06:10'], $this->times('2026-12-14'));
        $this->assertSame('2026-12-14', $this->last()->work_date);

        // Late, after midnight, and then the next night.
        $this->at('2026-12-16 00:30')->punch('in');
        $this->at('2026-12-16 06:00')->punch('out');
        $this->assertSame(['00:30', '06:00'], $this->times('2026-12-15'));
        $this->assertSame(150, $this->recordOf($this->ana, '2026-12-15')->late_minutes);
        $this->assertSame(2, AttendanceRecord::query()->count());
    }

    public function test_a_shift_that_starts_at_midnight(): void
    {
        $this->onNights('00:00', '08:00');
        $this->at('2026-12-14 23:50')->punch('in');
        $this->at('2026-12-15 08:05')->punch('out');
        $this->assertSame(['23:50', '08:05'], $this->times('2026-12-15'));
        $this->assertSame(0, $this->recordOf($this->ana, '2026-12-15')->late_minutes);
    }

    public function test_a_missing_time_in(): void
    {
        $this->at('2026-12-14 17:02')->punch('out')->assertJson(['message' => 'You have no time in for this day. Tell your HR contact.']);
        $this->assertSame([null, '17:02'], $this->times('2026-12-14'));
        $this->assertTrue($this->last()->is_flagged);

        // Yesterday's open day is not closed a day later.
        $this->at('2026-12-15 08:00')->punch('in');
        $this->at('2026-12-16 17:00')->punch('out');
        $this->assertSame(['08:00', null], $this->times('2026-12-15'));
        $this->assertSame([null, '17:00'], $this->times('2026-12-16'));

        $this->onNights();
        $this->at('2026-12-18 06:05')->punch('out');
        $this->assertSame([null, '06:05'], $this->times('2026-12-17'));
    }

    public function test_the_wrong_button_first(): void
    {
        $this->at('2026-12-14 07:58')->punch('out');
        $this->at('2026-12-14 08:05')->punch('in');
        $this->at('2026-12-14 17:00')->punch('out');
        $this->assertSame(['08:05', '17:00'], $this->times('2026-12-14'));
    }

    public function test_what_the_owner_typed_stays(): void
    {
        $this->at('2026-12-14 09:00');
        $this->type('07:45', null);
        $this->punch('in')->assertJson(['message' => 'Your company had already entered a time for this day, so that one was kept.']);
        $this->assertTrue($this->last()->is_flagged);
        // The time out was left empty, so the clock may fill it in.
        $this->at('2026-12-14 17:00')->punch('out');
        $this->assertSame(['07:45', '17:00'], $this->times('2026-12-14'));

        $this->at('2026-12-14 17:30');
        $this->type('07:45', '16:30');
        $this->at('2026-12-14 17:40')->punch('out');
        $this->assertSame(['07:45', '16:30'], $this->times('2026-12-14'));
        $this->assertSame('kept', $this->last()->note?->value);
    }

    public function test_a_time_the_owner_cleared_does_not_come_back(): void
    {
        $this->at('2026-12-14 08:00')->punch('in');
        $this->at('2026-12-14 17:00')->punch('out');
        $this->at('2026-12-14 17:05');
        $this->type('08:00', null);
        $this->at('2026-12-14 17:10')->punch('out');
        $this->assertSame(['08:00', null], $this->times('2026-12-14'));

        $this->type(null, null, status: 'absent');
        $this->at('2026-12-14 17:20')->punch('out');
        $this->assertSame(['absent', 'other_status'], [$this->recordOf($this->ana)->status->value, $this->last()->note?->value]);

        $this->actingAs($this->user)->record('2026-12-14', [$this->ana->id => ['status' => null]]);
        $this->at('2026-12-14 17:30')->punch('out');
        $this->assertSame([0, 'cleared'], [AttendanceRecord::query()->count(), $this->last()->note?->value]);
    }

    public function test_breaks_and_remarks_are_kept(): void
    {
        $this->at('2026-12-14 08:00')->punch('in');
        $this->at('2026-12-14 13:30');
        $this->actingAs($this->user)->record('2026-12-14', [$this->ana->id => $this->present('08:00', '13:20', break_out: '12:00', break_in: '13:00', remarks: 'Client visit')])
            ->assertSessionHasNoErrors();
        AttendanceRecord::query()->update(['time_out' => null]);
        $this->at('2026-12-14 17:00')->punch('out');

        $record = $this->recordOf($this->ana);
        $this->assertSame(['12:00', '13:00', '17:00', 'Client visit'], [$record->break_out, $record->break_in, $record->time_out, $record->remarks]);
    }

    public function test_rest_days_and_holidays_count_as_worked(): void
    {
        Holiday::factory()->create(['company_id' => $this->company->id, 'name' => 'Rizal Day', 'date' => '2026-12-30', 'type' => 'regular']);

        foreach (['2026-12-20', '2026-12-30'] as $date) {
            $this->at("{$date} 08:00")->punch('in');
            $this->at("{$date} 17:00")->punch('out');
            $record = $this->recordOf($this->ana, $date);
            $this->assertSame(['present', 480, 0], [$record->status->value, $record->worked_minutes, $record->late_minutes]);
        }
        $this->assertTrue($this->recordOf($this->ana, '2026-12-20')->is_rest_day);
        $this->assertSame('Rizal Day', $this->recordOf($this->ana, '2026-12-30')->holiday_name);
    }

    public function test_approved_leave_is_left_for_the_owner(): void
    {
        $type = LeaveType::factory()->create(['company_id' => $this->company->id, 'balance_basis' => 'yearly', 'eligibility' => 'everyone']);
        // Filed and approved the way the owner does it.
        $this->at('2026-12-11 09:00')->actingAs($this->user)->post(route('leave.requests.store'), [
            'employee_id' => $this->ana->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
        ])->assertSessionHasNoErrors();
        $this->post(route('leave.requests.approve', LeaveRequest::query()->sole()), ['past_limit' => true])->assertSessionHasNoErrors();

        $this->at('2026-12-14 08:00')->punch('in');
        $this->assertSame(['on_leave', true, 0], [$this->last()->note?->value, $this->last()->is_flagged, AttendanceRecord::query()->count()]);
    }

    public function test_someone_without_a_shift(): void
    {
        ShiftAssignment::query()->delete();
        $this->at('2026-12-14 09:00')->punch('in');
        $this->at('2026-12-15 01:00')->punch('out');
        $this->assertSame(['09:00', '01:00'], $this->times('2026-12-14'));
    }

    public function test_the_portal_offers_the_next_button(): void
    {
        $state = fn (string $next, ?string $time) => fn ($page) => $page->where('timeClock.next', $next)->where('timeClock.last.time', $time);

        $this->at('2026-12-14 08:00')->signIn($this->login)->get(route('portal.dashboard'))
            ->assertInertia(fn ($page) => $page->where('timeClock.next', 'in')->where('timeClock.last', null)->where('timeClock.phone.isUsable', true));
        $this->punch('in');
        $this->get(route('portal.dashboard'))->assertInertia($state('out', '08:00'));
        $this->at('2026-12-14 17:00')->punch('out');
        $this->get(route('portal.dashboard'))->assertInertia($state('in', '17:00'));
    }
}
