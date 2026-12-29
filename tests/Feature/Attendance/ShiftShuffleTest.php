<?php

namespace Tests\Feature\Attendance;

use App\Enums\BusinessType;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\ShiftPlanner;
use App\Support\Leave\LeaveDayCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Payroll\PayrollTestCase;

/**
 * Today is Friday 18 December 2026, so the next week starts on the 21st.
 */
class ShiftShuffleTest extends PayrollTestCase
{
    private const string START = '2026-12-21';

    private WorkShift $opening;

    private WorkShift $closing;

    protected function setUp(): void
    {
        parent::setUp();

        $make = fn (string $name, string $start, string $end) => WorkShift::factory()->create([
            'company_id' => $this->company->id, 'name' => $name, 'starts_at' => $start, 'ends_at' => $end, 'work_days' => [1, 2, 3, 4, 5, 6],
        ]);
        $this->opening = $make('Opening shift', '06:00', '15:00');
        $this->closing = $make('Closing shift', '14:00', '23:00');
    }

    /**
     * @return list<int>
     */
    private function team(int $count): array
    {
        return array_map(fn () => $this->employee(['date_hired' => '2025-01-06'])->id, range(1, $count));
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function choices(array $ids, array $changes = []): array
    {
        return [
            'employee_ids' => $ids, 'shift_ids' => [$this->opening->id, $this->closing->id], 'starts_on' => self::START, 'weeks' => 2,
            'mode' => 'shuffle', 'needs' => [$this->opening->id => 1, $this->closing->id => 1], 'rest_days' => 1, 'open_days' => [1, 2, 3, 4, 5, 6, 7],
            ...$changes,
        ];
    }

    /**
     * @param  array<int, list<int|null>>  $grid
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function rows(array $grid, array $changes = []): array
    {
        return [
            'shift_ids' => [$this->opening->id, $this->closing->id], 'starts_on' => self::START, 'weeks' => 1,
            'rows' => array_map(fn (int $id, array $cells) => compact('id', 'cells'), array_keys($grid), $grid), ...$changes,
        ];
    }

    /**
     * Opening shift for a week, off on the given weekdays.
     *
     * @return list<int>
     */
    private function week(int ...$rest): array
    {
        return array_map(fn (int $day) => in_array($day, $rest, true) ? 0 : $this->opening->id, range(1, 7));
    }

    public function test_a_food_service_company_starts_with_opening_and_closing_from_next_monday(): void
    {
        $this->company->forceFill(['business_type' => BusinessType::FoodService])->save();
        $this->team(2);

        $this->get(route('attendance.shifts.shuffle.create'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('attendance/shuffle-shifts')
            ->where('isReady', true)
            ->has('employees', 2)
            ->where('suggested', ['shift_ids' => [$this->opening->id, $this->closing->id], 'starts_on' => self::START, 'every_day' => true]));
    }

    public function test_what_is_proposed_can_be_saved_as_it_is(): void
    {
        $ids = $this->team(12);
        $choices = $this->choices($ids, ['needs' => [$this->opening->id => 5, $this->closing->id => 5]]);
        $made = $this->postJson(route('attendance.shifts.shuffle.preview'), $choices)->assertOk()->json();

        $this->assertSame(['2026-12-21', '2027-01-03'], [$made['start'], $made['end']]);
        $this->assertCount(12, $made['rows']);
        $this->assertSame(0, ShiftAssignment::query()->count());

        $grid = array_column($made['rows'], 'cells', 'id');
        $this->post(route('attendance.shifts.shuffle.store'), $this->rows($grid, ['weeks' => 2]))
            ->assertSessionHasNoErrors()->assertRedirect(route('attendance.shifts.week.show', ['week' => self::START]));

        // Every day reads back as it was shown.
        $shifts = ShiftPlanner::during($this->company, $ids, $made['start'], $made['end']);

        foreach ($grid as $id => $cells) {
            foreach ($cells as $day => $cell) {
                $date = CarbonImmutable::parse(self::START)->addDays($day);
                $shift = ShiftPlanner::on($shifts->get($id), $date->toDateString());
                $this->assertNotNull($shift);
                $this->assertSame($cell, in_array($date->dayOfWeekIso, $shift->work_days, true) ? $shift->id : 0);
            }
        }

        // One assignment per person and week is enough.
        $this->assertLessThanOrEqual(24, ShiftAssignment::query()->count());
        $this->assertStringContainsString('12 employees, 21 Dec 2026 to 3 Jan 2027', AuditLog::query()->latest('id')->firstOrFail()->description);
    }

    public function test_the_next_schedule_follows_the_last_one_without_long_runs(): void
    {
        $choices = $this->choices($this->team(12), ['needs' => [$this->opening->id => 5, $this->closing->id => 5]]);

        foreach ([self::START, '2027-01-04', '2027-01-18'] as $start) {
            $made = $this->postJson(route('attendance.shifts.shuffle.preview'), [...$choices, 'starts_on' => $start])->assertOk()->json();
            $this->assertNotContains('long', array_column($made['warnings'], 'type'));
            $this->post(route('attendance.shifts.shuffle.store'), $this->rows(array_column($made['rows'], 'cells', 'id'), ['starts_on' => $start, 'weeks' => 2]))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_changed_days_are_saved_and_the_old_shift_resumes(): void
    {
        $ana = $this->onShift(['date_hired' => '2025-01-06']);
        $cells = $this->week(3);
        $cells[4] = $this->closing->id;

        $this->post(route('attendance.shifts.shuffle.store'), $this->rows([$ana->id => $cells]))->assertSessionHasNoErrors();

        $this->assertSame([
            ['Day shift', '2026-01-01', '2026-12-20'],
            ['Opening shift', '2026-12-21', '2026-12-24'],
            ['Closing shift', '2026-12-25', '2026-12-25'],
            ['Opening shift', '2026-12-26', '2026-12-27'],
            ['Day shift', '2026-12-28', null],
        ], $this->assignmentsOf($ana));
        $this->assertTrue(DailySheet::planFor($ana, '2026-12-23')->isRestDay);
        // The shift itself has Sunday off, this person does not.
        $this->assertFalse(DailySheet::planFor($ana, '2026-12-27')->isRestDay);
        // Back on the usual shift, with its own rest days.
        $this->assertTrue(DailySheet::planFor($ana, '2027-01-02')->isRestDay);
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->opening->refresh()->work_days);
    }

    public function test_someone_can_be_off_for_a_whole_week(): void
    {
        [$id] = $this->team(1);
        $this->post(route('attendance.shifts.shuffle.store'), $this->rows([$id => array_fill(0, 7, 0)]))->assertSessionHasNoErrors();

        $this->assertSame([1, 2, 3, 4, 5, 6, 7], ShiftAssignment::query()->firstOrFail()->rest_days);
    }

    public function test_new_people_and_leavers_only_have_their_own_days(): void
    {
        $new = $this->employee(['date_hired' => '2026-12-24']);
        $leaver = $this->employee(['date_hired' => '2025-01-06', 'status' => 'resigned', 'end_date' => '2026-12-22']);

        $rows = array_column($this->postJson(route('attendance.shifts.shuffle.preview'), $this->choices([$new->id, $leaver->id], ['weeks' => 1]))
            ->assertOk()->json('rows'), 'cells', 'id');
        $this->assertSame([0, 1, 2], array_keys($rows[$new->id], null, true));
        $this->assertSame([2, 3, 4, 5, 6], array_keys($rows[$leaver->id], null, true));

        $this->post(route('attendance.shifts.shuffle.store'), $this->rows($rows))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-24', ShiftAssignment::query()->where('employee_id', $new->id)->min('starts_on'));
        $this->assertSame('2026-12-22', ShiftAssignment::query()->where('employee_id', $leaver->id)->max('ends_on'));

        // Days on which they do not work here cannot be filled in.
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$new->id => $this->week(7)]))->assertSessionHasErrors('schedule');
    }

    public function test_records_of_another_company_are_refused(): void
    {
        [$mine] = $this->team(1);
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id, 'date_hired' => '2025-01-06']);
        $shift = WorkShift::factory()->create(['company_id' => $this->otherCompany->id]);

        $this->postJson(route('attendance.shifts.shuffle.preview'), $this->choices([$mine, $theirs->id]))->assertJsonValidationErrors('employee_ids');
        $this->postJson(route('attendance.shifts.shuffle.preview'), $this->choices([$mine], ['shift_ids' => [$this->opening->id, $shift->id]]))
            ->assertJsonValidationErrors('shift_ids.1');
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$theirs->id => $this->week(7)]))->assertSessionHasErrors('employee_ids');
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$mine => [$shift->id, ...array_fill(0, 6, 0)]]))->assertSessionHasErrors('schedule');
        // One of the company's shifts, but not among the chosen ones.
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$mine => [$this->shift->id, ...array_fill(0, 6, 0)]]))->assertSessionHasErrors('schedule');
        $this->assertSame(0, ShiftAssignment::query()->count());

        $this->get(route('attendance.shifts.week.show', ['week' => self::START]))->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.id', $mine));
    }

    public function test_a_sent_schedule_has_to_be_complete(): void
    {
        [$id] = $this->team(1);

        foreach ([array_fill(0, 6, 0), array_fill(0, 8, 0), [null, ...array_fill(0, 6, 0)], ['0', ...array_fill(0, 6, 0)], [[1], ...array_fill(0, 6, 0)]] as $cells) {
            $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$id => $cells]))->assertSessionHasErrors();
        }

        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->choices([$id]))->assertSessionHasErrors('rows');
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$id => $this->week(7)], ['weeks' => 9]))->assertSessionHasErrors('weeks');
        $this->assertSame(0, ShiftAssignment::query()->count());
    }

    public function test_it_cannot_start_in_an_approved_payroll_and_warns_when_it_runs_into_one(): void
    {
        $ana = $this->worker();
        $this->approve($this->draft());

        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$ana->id => $this->week(7)], ['starts_on' => '2026-12-14']))
            ->assertSessionHasErrors('starts_on');
        $this->assertSame(1, ShiftAssignment::query()->count());

        $this->postJson(route('attendance.shifts.shuffle.preview'), $this->rows([$ana->id => array_slice($this->week(7), 2)], ['starts_on' => '2026-12-16']))->assertOk();

        // From before the payroll into it.
        $cells = [...array_slice($this->week(7), 5), ...$this->week(7)];
        $notes = $this->warnings($this->rows([$ana->id => $cells], ['starts_on' => '2026-11-28', 'weeks' => 2]))['notes'];
        $this->assertStringContainsString('1 Dec 2026 to 15 Dec 2026 is already approved', implode(' ', $notes));
        $this->assertStringContainsString('Attendance is already recorded on 1 Dec', implode(' ', $notes));
    }

    public function test_it_warns_about_short_nights_long_runs_and_leave(): void
    {
        [$id] = $this->team(1);
        $type = LeaveType::factory()->create(['company_id' => $this->company->id, 'name' => 'Vacation Leave', 'balance_basis' => 'none', 'eligibility' => 'everyone', 'counts_calendar_days' => false]);
        $this->post(route('leave.requests.store'), [
            'employee_id' => $id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-22', 'end_date' => '2026-12-22', 'decision' => 'approved',
        ])->assertSessionHasNoErrors();
        DB::table('leave_requests')->update(['status' => 'approved']);

        $cells = $this->week();
        $cells[0] = $this->closing->id;
        $warnings = $this->warnings($this->rows([$id => $cells]));

        $this->assertStringContainsString('has 7 hours between shifts before 22 Dec', $warnings['close'][0]);
        $this->assertStringContainsString('works 7 days in a row, 21 Dec to 27 Dec', $warnings['long'][0]);
        $this->assertStringContainsString('Vacation Leave, 22 Dec', $warnings['leave'][0]);
        $this->assertStringContainsString('1 employee has no shift after 27 Dec 2026', $warnings['notes'][0]);

        // A free Tuesday settles the first three.
        $cells[1] = 0;
        $this->assertSame(['notes'], array_keys($this->warnings($this->rows([$id => $cells]))));
        // Six days in a row is allowed, also right after a week off.
        $this->assertSame(['leave', 'notes'], array_keys($this->warnings($this->rows([$id => $this->week(7)]))));
    }

    public function test_the_days_around_the_period_count_for_the_warnings(): void
    {
        $id = $this->onShift(['date_hired' => '2025-01-06'], $this->closing)->id;

        // Sunday 20 December is off, so only the days after the period run on:
        // Tuesday to Sunday, then Monday to Saturday.
        $warnings = $this->warnings($this->rows([$id => $this->week(1)]));

        $this->assertStringContainsString('12 days in a row, 22 Dec to 2 Jan', $warnings['long'][0]);
        $this->assertArrayNotHasKey('notes', $warnings);
    }

    public function test_an_overnight_closing_shift_ends_on_the_next_day(): void
    {
        [$id] = $this->team(1);
        $this->closing->update(['starts_at' => '20:00', 'ends_at' => '05:00']);
        $cells = [$this->closing->id, $this->opening->id, 0, $this->closing->id, $this->closing->id, 0, 0];

        $warnings = $this->warnings($this->rows([$id => $cells]));
        $this->assertCount(1, $warnings['close']);
        $this->assertStringContainsString('has 1 hour between shifts before 22 Dec', $warnings['close'][0]);

        $this->post(route('attendance.shifts.shuffle.store'), $this->rows([$id => $cells]))->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-12-25 10:00', 'Asia/Manila'));
        $this->record('2026-12-24', [$id => $this->present('20:00', '05:00')])->assertSessionHasNoErrors();
        $record = AttendanceRecord::query()->where('employee_id', $id)->firstOrFail();
        $this->assertSame([480, 0, false], [$record->worked_minutes, $record->late_minutes, $record->is_rest_day]);
    }

    public function test_own_rest_days_count_in_attendance_leave_and_payroll(): void
    {
        // Same shift for both. Ana has her own rest day on Tuesdays.
        $ana = $this->worker();
        $ben = $this->worker();
        ShiftAssignment::query()->where('employee_id', $ana->id)->update(['rest_days' => json_encode([2])]);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 18:00', 'Asia/Manila'));

        foreach ([[$ana, true, false], [$ben, false, true]] as [$employee, $tuesday, $sunday]) {
            $this->assertSame($tuesday, DailySheet::planFor($employee, '2026-12-22')->isRestDay);
            $this->assertSame($sunday, DailySheet::planFor($employee, '2026-12-20')->isRestDay);
        }

        $type = LeaveType::factory()->create(['company_id' => $this->company->id, 'counts_calendar_days' => false]);
        $count = fn (Employee $employee) => array_keys(LeaveDayCounter::count($this->company, $employee, $type, '2026-12-19', '2026-12-22')->days);
        $this->assertSame(['2026-12-19', '2026-12-20', '2026-12-21'], $count($ana));
        $this->assertSame(['2026-12-21', '2026-12-22'], $count($ben));

        // Both work on Tuesday the 22nd.
        $this->record('2026-12-22', [$ana->id => $this->present(), $ben->id => $this->present()])->assertSessionHasNoErrors();
        $this->assertTrue($this->recordOf($ana, '2026-12-22')->is_rest_day);
        $this->assertFalse($this->recordOf($ben, '2026-12-22')->is_rest_day);

        $run = $this->draft(self::SECOND, '2026-12-31');
        $rest = fn (Employee $employee) => array_filter(array_keys($this->linesOf($run, $employee)), fn (string $code) => str_contains($code, 'rest'));
        $this->assertNotSame([], $rest($ana));
        $this->assertSame([], $rest($ben));

        // Records of before keep the schedule they were saved with.
        $this->assertFalse($this->recordOf($ana, '2026-12-08')->is_rest_day);
    }

    public function test_the_week_shows_the_saved_schedule_and_prints_without_the_kind_of_leave(): void
    {
        [$ana, $ben] = $this->team(2);
        $this->post(route('attendance.shifts.shuffle.store'), $this->rows([$ana => $this->week(2), $ben => $this->week(3)]))->assertSessionHasNoErrors();

        // Any day of the week opens it.
        $this->get(route('attendance.shifts.week.show', ['week' => '2026-12-24']))->assertOk()->assertInertia(fn ($page) => $page
            ->component('attendance/week')->where('week', self::START)->has('days', 7)->has('rows', 2)
            ->where('shifts.0.name', 'Opening shift')->where('shifts.0.counts', [2, 1, 1, 2, 2, 2, 2]));

        $file = $this->get(route('attendance.shifts.week.pdf', ['week' => self::START]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $file->getContent());

        foreach (['2026-02-31', 'x', '9999-99-99'] as $week) {
            $this->get(route('attendance.shifts.week.show', ['week' => $week]))->assertOk()->assertInertia(fn ($page) => $page->where('week', self::MONDAY));
        }
    }

    public function test_everything_else_works_before_the_migration(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MySQL ends the transaction of the test when a column is dropped.');
        }

        Schema::table('shift_assignments', fn ($table) => $table->dropColumn('rest_days'));
        $this->assertFalse(Schema::hasColumn('shift_assignments', 'rest_days'));
        $ana = $this->worker();

        $this->get(route('attendance.shifts.shuffle.create'))->assertOk()->assertInertia(fn ($page) => $page->where('isReady', false));
        $this->postJson(route('attendance.shifts.shuffle.preview'), $this->choices([$ana->id]))->assertJsonValidationErrors('schedule');
        $this->from('/')->post(route('attendance.shifts.shuffle.store'), $this->rows([$ana->id => $this->week(7)]))->assertSessionHasErrors('schedule');

        foreach (['attendance.shifts.index', 'attendance.shifts.week.show', 'attendance.shifts.week.pdf', 'attendance.daily.show', 'attendance.reports.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        // Assigning over a period, with the old shift resuming, still works.
        $this->post(route('attendance.shifts.store'), [
            'target' => 'all', 'work_shift_id' => $this->opening->id, 'starts_on' => self::START, 'ends_on' => '2026-12-27',
        ])->assertSessionHasNoErrors();
        $this->assertCount(3, $this->assignmentsOf($ana));
        $this->assertTrue(DailySheet::planFor($ana, '2026-12-27')->isRestDay);
        $this->draft();
    }

    /**
     * @param  array<string, mixed>  $rows
     * @return array<string, list<string>>
     */
    private function warnings(array $rows): array
    {
        $groups = $this->postJson(route('attendance.shifts.shuffle.preview'), $rows)->assertOk()->json('warnings');

        return array_map(fn (array $items) => array_column($items, 'text'), array_column($groups, 'items', 'type'));
    }
}
