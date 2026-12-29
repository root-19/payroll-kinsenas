<?php

namespace App\Support\Attendance;

use App\Models\WorkShift;

/**
 * Works out the minutes of one day. Keep resources/js/lib/attendance.ts the
 * same: it shows these results while the user types.
 *
 * Times are HH:MM in Philippine time, which has no daylight saving, and become
 * minutes counted from midnight of the work date. An overnight shift therefore
 * belongs to the day it starts.
 *
 * On a scheduled workday:
 * - Arriving within the grace period counts as on time. After it, late runs
 *   from the start of the shift.
 * - Work before the shift starts does not count.
 * - Leaving before the end is undertime, and so is a recorded break that is
 *   longer than the shift's.
 * - Staying after the end is overtime. It never cancels late or undertime.
 * - Half-day leave covers half of the paid hours that were missed.
 *
 * On a rest day, a non-working holiday or a day without a shift there is no
 * late or undertime, and overtime starts after eight hours.
 *
 * Without a recorded break, the shift's break comes off once someone was there
 * for more than five hours, or for more than half of a shift of up to six.
 */
final class AttendanceCalculator
{
    public const int NORMAL_DAY = 480;

    /**
     * Break when there is no shift to take it from.
     */
    private const int DEFAULT_BREAK = 60;

    private const int HOURS_WITHOUT_BREAK = 300;

    private const int DAY = 1440;

    private const int HALF_DAY = 720;

    public static function calculate(
        DaySchedule $schedule,
        ?string $timeIn,
        ?string $timeOut,
        ?string $breakOut = null,
        ?string $breakIn = null,
    ): AttendanceMinutes {
        [$in, $breakStart, $breakEnd, $out] = self::place($schedule, $timeIn, $breakOut, $breakIn, $timeOut);
        $recordedBreak = $breakStart !== null && $breakEnd !== null ? $breakEnd - $breakStart : null;

        return $schedule->hasShift() && ! $schedule->isDayOff()
            ? self::workday($schedule, $in, $out, $recordedBreak)
            : self::openDay($schedule, $in, $out, $recordedBreak);
    }

    /**
     * Put the times in order on a clock that starts at midnight of the work
     * date. Each one is the first such time after the one before it.
     *
     * @return array{int|null, int|null, int|null, int|null} In, break out, break in, out
     */
    public static function place(DaySchedule $schedule, ?string $timeIn, ?string $breakOut, ?string $breakIn, ?string $timeOut): array
    {
        $start = $schedule->startsAt === null ? null : self::minutes($schedule->startsAt);

        if ($timeIn === null) {
            $out = $timeOut === null ? null : self::minutes($timeOut);

            // Nobody leaves before the shift starts.
            return [null, null, null, $out !== null && $start !== null && $out <= $start ? $out + self::DAY : $out];
        }

        $in = self::minutes($timeIn);

        if ($start !== null && $in < $start - self::HALF_DAY) {
            // 00:30 for a shift that starts at 22:00 is after midnight.
            $in += self::DAY;
        } elseif ($start !== null && $start < 240 && $in > $start + self::HALF_DAY) {
            // 23:50 for a shift that starts at midnight is the day before.
            $in -= self::DAY;
        }

        $breakStart = $breakOut === null || $breakIn === null ? null : self::after($in, $breakOut);
        $breakEnd = $breakStart === null ? null : self::after($breakStart, (string) $breakIn);

        return [$in, $breakStart, $breakEnd, $timeOut === null ? null : self::after($breakEnd ?? $in, $timeOut)];
    }

    /**
     * Turn HH:MM into minutes from midnight.
     */
    public static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private static function workday(DaySchedule $schedule, ?int $in, ?int $out, ?int $recordedBreak): AttendanceMinutes
    {
        $start = self::minutes((string) $schedule->startsAt);
        $length = WorkShift::lengthInMinutes((string) $schedule->startsAt, (string) $schedule->endsAt);
        $end = $start + $length;
        $paid = max(0, $length - $schedule->breakMinutes);
        $grace = $schedule->graceMinutes;

        $late = $in === null ? 0 : min(max($in - $start, 0), $length);
        $late = $late > $grace ? $late : 0;
        // A time in within the grace period counts from the start.
        $workFrom = $late > 0 ? $start + $late : $start;
        $undertime = $out === null ? 0 : $end - min(max($out, $start), $end);
        $worked = $break = $overtime = 0;

        if ($in !== null && $out !== null) {
            $present = max(0, min($out, $end) - max($in, $start));
            $break = $recordedBreak ?? self::usualBreak($present, $schedule->breakMinutes, $length);
            $worked = min(max(0, min($out, $end) - $workFrom - $break), $paid);
            $overtime = max(0, $out - max($end, $in));

            // Someone who worked only the morning took no break, so the break
            // is not part of the hours missed.
            $unusedBreak = max(0, $schedule->breakMinutes - $break);
            $offUndertime = min($unusedBreak, $undertime);
            $undertime -= $offUndertime;

            if ($recordedBreak === null) {
                $late -= min($unusedBreak - $offUndertime, $late);
            } else {
                $undertime += max(0, $recordedBreak - $schedule->breakMinutes);
            }
        }

        $late = min($late, $paid);
        $undertime = min($undertime, $paid);

        if ($schedule->isHalfDayLeave) {
            $leave = intdiv($paid, 2);

            if ($late > $undertime) {
                $late = max(0, $late - $leave);
                $late = $late > $grace ? $late : 0;
            } else {
                $undertime = max(0, $undertime - $leave);
            }
        }

        return new AttendanceMinutes($worked, $break, $late, $undertime, $overtime, $in === null || $out === null);
    }

    private static function openDay(DaySchedule $schedule, ?int $in, ?int $out, ?int $recordedBreak): AttendanceMinutes
    {
        if ($in === null || $out === null) {
            return new AttendanceMinutes(isIncomplete: true);
        }

        $break = $recordedBreak ?? self::usualBreak(
            $out - $in,
            $schedule->hasShift() ? $schedule->breakMinutes : self::DEFAULT_BREAK,
        );
        $total = max(0, $out - $in - $break);

        return new AttendanceMinutes(
            worked: min($total, self::NORMAL_DAY),
            break: $break,
            overtime: max(0, $total - self::NORMAL_DAY),
        );
    }

    private static function usualBreak(int $present, int $break, ?int $shiftLength = null): int
    {
        $limit = $shiftLength !== null && $shiftLength <= 360 ? intdiv($shiftLength, 2) : self::HOURS_WITHOUT_BREAK;

        return $present > $limit ? $break : 0;
    }

    private static function after(int $previous, string $time): int
    {
        // PHP keeps the sign, so add a day before taking the remainder again.
        $wait = ((self::minutes($time) - $previous) % self::DAY + self::DAY) % self::DAY;

        return $previous + ($wait === 0 ? self::DAY : $wait);
    }
}
