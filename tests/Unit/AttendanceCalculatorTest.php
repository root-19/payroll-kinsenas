<?php

namespace Tests\Unit;

use App\Enums\HolidayType;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DaySchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    private static function shift(string $start = '08:00', string $end = '17:00', int $break = 60, int $grace = 10, mixed ...$more): DaySchedule
    {
        return new DaySchedule(1, 'Shift', $start, $end, $break, $grace, ...$more);
    }

    /**
     * @param  list<string|null>  $times  In, out, break out, break in
     * @param  array{int, int, int, int, int}  $expected  Worked, break, late, undertime, overtime
     */
    #[DataProvider('days')]
    public function test_it_works_out_the_minutes(DaySchedule $schedule, array $times, array $expected, bool $incomplete = false): void
    {
        $day = AttendanceCalculator::calculate($schedule, ...$times);

        $this->assertSame($expected, [$day->worked, $day->break, $day->late, $day->undertime, $day->overtime]);
        $this->assertSame($incomplete, $day->isIncomplete);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function days(): array
    {
        $night = self::shift('22:00', '06:00');
        $midnight = self::shift('00:00', '08:00');
        $short = self::shift('09:00', '13:30', 30, 0);
        $restDay = self::shift(isRestDay: true);
        $halfLeave = self::shift(isHalfDayLeave: true, leaveName: 'Vacation Leave');

        return [
            'full day' => [self::shift(), ['08:00', '17:00'], [480, 60, 0, 0, 0]],
            'early in does not count' => [self::shift(), ['07:15', '17:00'], [480, 60, 0, 0, 0]],
            'last minute of grace' => [self::shift(), ['08:10', '17:00'], [480, 60, 0, 0, 0]],
            'one minute past grace counts from the start' => [self::shift(), ['08:11', '17:00'], [469, 60, 11, 0, 0]],
            'no grace' => [self::shift(grace: 0), ['08:01', '17:00'], [479, 60, 1, 0, 0]],
            'undertime' => [self::shift(), ['08:00', '16:30'], [450, 60, 0, 30, 0]],
            'overtime' => [self::shift(), ['08:00', '19:30'], [480, 60, 0, 0, 150]],
            'overtime does not cancel late' => [self::shift(), ['09:00', '18:00'], [420, 60, 60, 0, 60]],
            'morning only' => [self::shift(), ['08:00', '12:00'], [240, 0, 0, 240, 0]],
            'afternoon only' => [self::shift(), ['13:00', '17:00'], [240, 0, 240, 0, 0]],
            'exactly five hours needs no break' => [self::shift(), ['08:00', '13:00'], [300, 0, 0, 180, 0]],
            'more than five hours takes the break' => [self::shift(), ['08:00', '13:01'], [241, 60, 0, 239, 0]],
            'recorded break' => [self::shift(), ['08:00', '17:00', '12:00', '13:00'], [480, 60, 0, 0, 0]],
            'long break is undertime' => [self::shift(), ['08:00', '17:00', '12:00', '13:25'], [455, 85, 0, 25, 0]],
            'short break does not add hours' => [self::shift(), ['08:00', '17:00', '12:00', '12:30'], [480, 30, 0, 0, 0]],
            'short break does not cancel late' => [self::shift(), ['08:30', '17:00', '12:00', '12:30'], [480, 30, 30, 0, 0]],
            'half a break is ignored' => [self::shift(), ['08:00', '17:00', '12:00', null], [480, 60, 0, 0, 0]],
            'came after the shift' => [self::shift(), ['18:00', '20:00'], [0, 0, 480, 0, 120]],
            'left before the shift' => [self::shift(), ['07:00', '07:30'], [0, 0, 0, 480, 0]],
            'no time out' => [self::shift(), ['08:20', null], [0, 0, 20, 0, 0], true],
            'no time in' => [self::shift(), [null, '16:00'], [0, 0, 0, 60, 0], true],
            'no times' => [self::shift(), [null, null], [0, 0, 0, 0, 0], true],

            'night shift' => [$night, ['22:00', '06:00'], [420, 60, 0, 0, 0]],
            'night shift, late after midnight' => [$night, ['00:30', '06:00'], [270, 60, 150, 0, 0]],
            'night shift, left before midnight' => [$night, ['22:00', '23:30'], [90, 0, 0, 330, 0]],
            'night shift, overtime' => [$night, ['21:50', '07:15'], [420, 60, 0, 0, 75]],
            'night shift, break across midnight' => [$night, ['22:00', '06:00', '23:45', '00:45'], [420, 60, 0, 0, 0]],
            'night shift, no time in' => [$night, [null, '05:00'], [0, 0, 0, 60, 0], true],
            'starts at midnight, in the evening before' => [$midnight, ['23:50', '08:00'], [420, 60, 0, 0, 0]],
            'starts at midnight, late' => [$midnight, ['00:15', '08:00'], [405, 60, 15, 0, 0]],
            'day shift, overtime past midnight' => [self::shift(), ['08:00', '00:30'], [480, 60, 0, 0, 450]],

            'short shift' => [$short, ['09:00', '13:30'], [240, 30, 0, 0, 0]],
            'short shift, late' => [$short, ['09:45', '13:30'], [195, 30, 45, 0, 0]],

            'rest day has no late' => [$restDay, ['10:00', '15:00'], [300, 0, 0, 0, 0]],
            'rest day over eight hours' => [$restDay, ['08:00', '19:00'], [480, 60, 0, 0, 120]],
            'regular holiday' => [self::shift(holidayType: HolidayType::Regular), ['09:00', '16:00'], [360, 60, 0, 0, 0]],
            'special working day is a workday' => [self::shift(holidayType: HolidayType::SpecialWorking), ['09:00', '17:00'], [420, 60, 60, 0, 0]],
            'holiday on a rest day, overnight' => [self::shift('22:00', '06:00', isRestDay: true, holidayType: HolidayType::Regular), ['22:00', '08:00'], [480, 60, 0, 0, 60]],
            'no shift' => [new DaySchedule, ['08:00', '18:00'], [480, 60, 0, 0, 60]],
            'no shift, past midnight' => [new DaySchedule, ['20:00', '01:00'], [300, 0, 0, 0, 0]],

            'leave in the morning' => [$halfLeave, ['13:00', '17:00'], [240, 0, 0, 0, 0]],
            'leave in the afternoon' => [$halfLeave, ['08:00', '12:00'], [240, 0, 0, 0, 0]],
            'late after morning leave' => [$halfLeave, ['13:20', '17:00'], [220, 0, 20, 0, 0]],
            'late before afternoon leave' => [$halfLeave, ['08:30', '12:00'], [210, 0, 30, 0, 0]],
        ];
    }

    /**
     * Without a recorded break, every paid minute of a workday is either
     * worked, late or undertime.
     */
    public function test_a_workday_adds_up(): void
    {
        foreach ([self::shift(), self::shift('22:00', '06:00'), self::shift('06:00', '18:00', 90, 0), self::shift('09:00', '13:30', 30, 5)] as $schedule) {
            $paid = AttendanceCalculator::calculate($schedule, $schedule->startsAt, $schedule->endsAt)->worked;
            $start = AttendanceCalculator::minutes((string) $schedule->startsAt);

            for ($in = -30; $in < $paid; $in += 7) {
                for ($out = $in + 1; $out < $paid + 200; $out += 13) {
                    $time = fn (int $minutes) => sprintf('%02d:%02d', intdiv(($start + $minutes + 1440) % 1440, 60), ($start + $minutes + 1440) % 60);
                    $day = AttendanceCalculator::calculate($schedule, $time($in), $time($out));

                    $this->assertSame($paid, $day->worked + $day->late + $day->undertime, "{$schedule->startsAt} {$time($in)} {$time($out)}");
                }
            }
        }
    }
}
