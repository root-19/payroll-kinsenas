<?php

namespace Tests\Feature\Leave;

use App\Enums\HalfDay;
use App\Enums\HolidayType;
use App\Models\Holiday;
use App\Models\WorkShift;
use App\Support\Attendance\ShiftPlanner;
use App\Support\Leave\LeaveDayCounter;

class LeaveDayCounterTest extends LeaveTestCase
{
    public function test_weekends_and_non_working_holidays_are_skipped(): void
    {
        Holiday::factory()->create(['company_id' => $this->company->id, 'name' => 'Independence Day', 'date' => '2026-06-12', 'type' => HolidayType::Regular]);
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-06-11', 'type' => HolidayType::SpecialWorking]);
        Holiday::factory()->create(['company_id' => $this->otherCompany->id, 'date' => '2026-06-10', 'type' => HolidayType::Regular]);

        $count = LeaveDayCounter::count($this->company, $this->employee(), $this->type(), '2026-06-08', '2026-06-15');

        // Monday to Thursday, and the Monday after.
        $this->assertSame(5.0, $count->total());
        $this->assertSame([
            ['date' => '2026-06-12', 'reason' => 'Independence Day'],
            ['date' => '2026-06-13', 'reason' => 'Rest day'],
            ['date' => '2026-06-14', 'reason' => 'Rest day'],
        ], $count->skipped);
        $this->assertStringContainsString('Monday to Friday', (string) $count->note);
    }

    public function test_the_assigned_shift_sets_the_work_days(): void
    {
        $employee = $this->employee();
        // Works nights, Friday to Tuesday.
        $night = WorkShift::factory()->create([
            'company_id' => $this->company->id, 'starts_at' => '22:00', 'ends_at' => '06:00', 'work_days' => [1, 2, 5, 6, 7],
        ]);
        ShiftPlanner::assign($this->company, [$employee->id], $night, '2026-06-01');

        $count = LeaveDayCounter::count($this->company, $employee, $this->type(), '2026-06-05', '2026-06-10');

        // An overnight shift counts on the date it starts, once.
        $this->assertSame(['2026-06-05', '2026-06-06', '2026-06-07', '2026-06-08', '2026-06-09'], array_keys($count->days));
        $this->assertNull($count->note);
    }

    public function test_without_a_shift_the_only_shift_of_the_company_is_used(): void
    {
        WorkShift::factory()->create(['company_id' => $this->company->id, 'name' => 'Day Shift', 'work_days' => [1, 2, 3, 4, 5, 6]]);

        $count = LeaveDayCounter::count($this->company, $this->employee(), $this->type(), '2026-06-06', '2026-06-07');

        $this->assertSame(1.0, $count->total());
        $this->assertStringContainsString('Day Shift', (string) $count->note);
    }

    public function test_calendar_days_count_every_day_across_the_year_end(): void
    {
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-12-25', 'type' => HolidayType::Regular]);
        $type = $this->type('Maternity Leave', ['balance_basis' => 'event', 'counts_calendar_days' => true, 'days_per_year' => 105]);

        $count = LeaveDayCounter::count($this->company, $this->employee(), $type, '2026-12-01', '2027-03-15');

        $this->assertSame(105.0, $count->total());
        $this->assertSame([], $count->skipped);
        $this->assertSame([31.0, 74.0], array_map(array_sum(...), array_values($count->byYear())));
    }

    public function test_a_half_day_counts_as_half(): void
    {
        $count = LeaveDayCounter::count($this->company, $this->employee(), $this->type(), '2026-06-08', '2026-06-08', HalfDay::Morning);

        $this->assertSame(['2026-06-08' => 0.5], $count->days);
    }
}
