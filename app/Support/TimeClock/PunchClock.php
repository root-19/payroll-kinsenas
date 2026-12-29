<?php

namespace App\Support\TimeClock;

use App\Enums\AttendanceStatus;
use App\Enums\PunchAction;
use App\Enums\PunchNote;
use App\Models\AttendanceRecord;
use App\Models\ClockPunch;
use App\Models\Company;
use App\Models\Employee;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\DaySchedule;
use App\Support\PayPeriods;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records a punch and puts its time into the attendance: the first time in and
 * the last time out of a day.
 *
 * A time is only replaced when the clock wrote it. As soon as the owner types
 * another one in Daily Attendance, that one stays, and the punch says so.
 */
final class PunchClock
{
    /** The same button again within this many seconds is a double tap. */
    private const int DOUBLE_TAP = 120;

    /** Nobody works longer than this, in minutes. The daily sheet agrees. */
    private const int LONGEST_DAY = 20 * 60;

    /** After timing out, a later time out within this time moves the end. */
    private const int CORRECTION = 4 * 60;

    /** How far from the end of the shift a time out without a time in may be. */
    private const int NEAR_END = 6 * 60;

    /**
     * @return array{punch: ClockPunch, isRepeat: bool}
     */
    public static function punch(Employee $employee, PunchAction $action, Location $location, ?string $ip, string $challengeHash): array
    {
        return DB::transaction(function () use ($employee, $action, $location, $ip, $challengeHash): array {
            // The lock of the daily sheet, so neither overwrites the other.
            Company::query()->whereKey($employee->company_id)->lockForUpdate()->first();

            // Taken after the wait, so that punches are in order.
            $now = now()->startOfSecond();
            $latest = self::latest($employee);

            if ($latest !== null && $latest->action === $action && $latest->punched_at->diffInSeconds($now, true) < self::DOUBLE_TAP) {
                return ['punch' => $latest, 'isRepeat' => true];
            }

            $date = $action === PunchAction::In ? self::dateForIn($employee) : self::dateForOut($employee);
            [$isApplied, $note] = self::apply($employee, $action, $date);

            return ['punch' => ClockPunch::query()->create([
                'company_id' => $employee->company_id,
                'employee_id' => $employee->id,
                'action' => $action,
                'punched_at' => $now,
                'work_date' => $date,
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'accuracy_m' => $location->accuracy,
                'distance_m' => $location->distance,
                'work_site_id' => $location->site?->id,
                'site_name' => $location->site?->name,
                'ip_address' => $ip,
                'place' => $location->place,
                'is_applied' => $isApplied,
                'note' => $note,
                'is_flagged' => ! $location->place->isInside() || $note?->needsReview() === true,
                'challenge_hash' => $challengeHash,
            ]), 'isRepeat' => false];
        });
    }

    /**
     * Say which button comes next, and what the last punch was.
     *
     * @return array{next: string, last: array{action: string, date: string, time: string}|null}
     */
    public static function state(Employee $employee): array
    {
        $latest = self::latest($employee);
        $isOpen = $latest?->action === PunchAction::In
            && $latest->punched_at->diffInMinutes(now(), true) <= self::LONGEST_DAY;

        return [
            'next' => ($isOpen ? PunchAction::Out : PunchAction::In)->value,
            'last' => $latest === null ? null : [
                'action' => $latest->action->value,
                'date' => $latest->localTime()->toDateString(),
                'time' => $latest->localTime()->format('H:i'),
            ],
        ];
    }

    /**
     * Find the day a time in belongs to: of the shifts that this time can
     * start, the closest one. Today when none fits.
     */
    private static function dateForIn(Employee $employee): string
    {
        $best = PayPeriods::today()->toDateString();
        $closest = null;

        foreach (self::dates() as $date => $now) {
            $plan = self::plan($employee, $date);

            if (! $plan->hasShift() || AttendanceCalculator::place($plan, self::clock($now), null, null, null)[0] !== $now) {
                continue;
            }

            [$start, , , $end] = AttendanceCalculator::place($plan, $plan->startsAt, null, null, $plan->endsAt);

            // Yesterday's shift can still be started until it ends.
            if ($now >= 1440 && $now >= $end) {
                continue;
            }

            if ($closest === null || abs($now - $start) < $closest) {
                [$best, $closest] = [$date, abs($now - $start)];
            }
        }

        return $best;
    }

    /**
     * Find the day a time out belongs to: the one that was timed in, or else
     * the one whose shift ends about now. Today when none fits.
     */
    private static function dateForOut(Employee $employee): string
    {
        foreach (self::dates() as $date => $now) {
            $record = self::record($employee, $date);
            $schedule = $record === null ? self::plan($employee, $date) : DaySchedule::recorded($record);
            $punches = self::punches($employee, $date);
            $in = $record->time_in ?? $punches->first(fn (ClockPunch $punch) => $punch->action === PunchAction::In)?->localTime()->format('H:i');

            if ($in === null) {
                continue;
            }

            [$start, , , $out] = AttendanceCalculator::place($schedule, $in, $record?->break_out, $record?->break_in, $record?->time_out);
            $isOpen = $out === null || $punches->last()?->action === PunchAction::In;

            if ($now >= $start && $now - $start <= self::LONGEST_DAY && ($isOpen || $now - $out <= self::CORRECTION)) {
                return $date;
            }
        }

        $best = PayPeriods::today()->toDateString();
        $closest = self::NEAR_END + 1;

        foreach (self::dates() as $date => $now) {
            $plan = self::plan($employee, $date);

            if (! $plan->hasShift() || AttendanceCalculator::place($plan, null, null, null, self::clock($now))[3] !== $now) {
                continue;
            }

            $end = (int) AttendanceCalculator::place($plan, $plan->startsAt, null, null, $plan->endsAt)[3];

            if (abs($now - $end) < $closest) {
                [$best, $closest] = [$date, abs($now - $end)];
            }
        }

        return $best;
    }

    /**
     * Put the time into the attendance record of the day, if it may.
     *
     * @return array{bool, PunchNote|null}
     */
    private static function apply(Employee $employee, PunchAction $action, string $date): array
    {
        $record = self::record($employee, $date);
        $schedule = $record === null ? self::plan($employee, $date) : DaySchedule::recorded($record);

        if ($record !== null && $record->status !== AttendanceStatus::Present) {
            return [false, PunchNote::OtherStatus];
        }

        if ($record === null && $schedule->leaveName !== null && ! $schedule->isHalfDayLeave) {
            return [false, PunchNote::OnLeave];
        }

        $time = self::clock(DailySheet::minutesNow($date));
        // What the clock itself wrote so far.
        $used = self::punches($employee, $date)->filter(fn (ClockPunch $punch) => $punch->is_applied);
        $clockIn = $used->first(fn (ClockPunch $punch) => $punch->action === PunchAction::In)?->localTime()->format('H:i');
        $clockOut = $used->last(fn (ClockPunch $punch) => $punch->action === PunchAction::Out)?->localTime()->format('H:i');

        // The owner took out what the clock had recorded for this day.
        if ($record === null && $used->isNotEmpty()) {
            return [false, PunchNote::Cleared];
        }

        $entry = [
            'status' => AttendanceStatus::Present->value,
            ...($record?->only(['time_in', 'break_out', 'break_in', 'time_out', 'remarks'])
                ?? ['time_in' => null, 'break_out' => null, 'break_in' => null, 'time_out' => null, 'remarks' => null]),
        ];

        if ($action === PunchAction::In) {
            if ($clockIn !== null && $entry['time_in'] === $clockIn) {
                return [false, PunchNote::EarlierIn];
            }

            if ($entry['time_in'] !== null || $clockIn !== null) {
                return [false, PunchNote::Kept];
            }

            $entry['time_in'] = $time;

            // A time out before the first time in was the wrong button.
            if ($entry['time_out'] !== null && $entry['time_out'] === $clockOut) {
                $entry['time_out'] = null;
            }
        } else {
            if ($entry['time_out'] !== $clockOut) {
                return [false, PunchNote::Kept];
            }

            $entry['time_out'] = $time;
        }

        // The calculator reads a time that does not fit as one of another day.
        [$in, , , $out] = AttendanceCalculator::place(
            $schedule, $entry['time_in'], $entry['break_out'], $entry['break_in'], $entry['time_out'],
        );

        if (($action === PunchAction::In ? $in : $out) !== DailySheet::minutesNow($date)
            || ($in !== null && $out !== null && $out - $in > self::LONGEST_DAY)) {
            return [false, PunchNote::Unclear];
        }

        ($record ?? new AttendanceRecord(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'work_date' => $date]))
            ->enter($schedule, $entry)
            ->save();

        return [true, $entry['time_in'] === null ? PunchNote::MissingIn : null];
    }

    /**
     * Tomorrow, today and yesterday, each with the minutes since its midnight.
     * Tomorrow is there for a shift that starts at midnight.
     *
     * @return array<string, int>
     */
    private static function dates(): array
    {
        $today = PayPeriods::today();
        $dates = [$today->addDay()->toDateString(), $today->toDateString(), $today->subDay()->toDateString()];

        return array_combine($dates, array_map(DailySheet::minutesNow(...), $dates));
    }

    private static function clock(int $minutes): string
    {
        $minutes = ($minutes % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function plan(Employee $employee, string $date): DaySchedule
    {
        return DailySheet::planFor($employee, $date);
    }

    private static function record(Employee $employee, string $date): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('employee_id', $employee->id)->where('work_date', $date)->first();
    }

    private static function latest(Employee $employee): ?ClockPunch
    {
        return ClockPunch::query()->where('employee_id', $employee->id)->latest('id')->first();
    }

    /**
     * @return Collection<int, ClockPunch>
     */
    private static function punches(Employee $employee, string $date): Collection
    {
        return ClockPunch::query()->where('employee_id', $employee->id)->where('work_date', $date)
            ->orderBy('id')->get()->toBase();
    }
}
