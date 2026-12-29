<?php

namespace Tests\Feature\TimeClock;

use App\Support\Attendance\ShiftPlanner;

class OwnRestDayTest extends TimeClockTestCase
{
    public function test_a_punch_and_the_portal_follow_the_persons_own_rest_days(): void
    {
        ShiftPlanner::replace($this->company, [$this->ana->id => [[
            'work_shift_id' => $this->shift->id, 'rest_days' => [2], 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-31',
        ]]], '2026-12-14', '2026-12-31');

        // Tuesday, a work day of the shift.
        $this->at('2026-12-15 08:00')->register($this->login, $this->phone);
        $this->punch('in')->assertOk();
        $this->assertTrue($this->recordOf($this->ana, '2026-12-15')->is_rest_day);

        // Saturday, a rest day of the shift.
        $this->at('2026-12-19 08:00');
        $this->punch('in')->assertOk();
        $this->assertFalse($this->recordOf($this->ana, '2026-12-19')->is_rest_day);

        $this->signIn($this->login)->get(route('portal.attendance'))->assertOk()->assertInertia(fn ($page) => $page
            ->has('upcoming', 14)
            ->where('upcoming.0.date', '2026-12-19')->where('upcoming.0.schedule.is_rest_day', false)
            ->where('upcoming.3.date', '2026-12-22')->where('upcoming.3.schedule.is_rest_day', true));
    }
}
