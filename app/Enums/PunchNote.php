<?php

namespace App\Enums;

/**
 * What the owner should know about how a punch went into the attendance.
 */
enum PunchNote: string
{
    case EarlierIn = 'earlier_in';
    case MissingIn = 'missing_in';
    case Kept = 'kept';
    case OtherStatus = 'other_status';
    case Cleared = 'cleared';
    case OnLeave = 'on_leave';
    case Unclear = 'unclear';

    /**
     * Determine if someone should look at the attendance of that day.
     */
    public function needsReview(): bool
    {
        return $this !== self::EarlierIn;
    }

    /**
     * For the owner.
     */
    public function label(): string
    {
        return match ($this) {
            self::EarlierIn => 'Already timed in. The first time in counts.',
            self::MissingIn => 'There is no time in for this day.',
            self::Kept => 'Not used. The time typed in Daily Attendance was kept.',
            self::OtherStatus => 'Not used. The day has another status in Daily Attendance.',
            self::Cleared => 'Not used. The attendance of this day was removed in Daily Attendance.',
            self::OnLeave => 'Not used. There is approved leave on this day.',
            self::Unclear => 'Not used. The time does not fit the shift or the other times of the day.',
        };
    }

    /**
     * For the employee, right after the punch.
     */
    public function message(): string
    {
        return match ($this) {
            self::EarlierIn => 'You had already timed in. Your first time in counts.',
            self::MissingIn => 'You have no time in for this day. Tell your HR contact.',
            self::Kept => 'Your company had already entered a time for this day, so that one was kept.',
            self::OtherStatus => 'Your company recorded another status for this day. Tell your HR contact if that is wrong.',
            self::Cleared => 'Your company removed the attendance of this day, so your HR contact will check it.',
            self::OnLeave => 'You are on approved leave, so your attendance was not changed. Tell your HR contact that you worked.',
            self::Unclear => 'The time does not fit your schedule, so your HR contact will check it.',
        };
    }
}
