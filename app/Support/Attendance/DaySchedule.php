<?php

namespace App\Support\Attendance;

use App\Enums\HolidayType;
use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;

/**
 * What one employee was scheduled for on one day: the shift, whether it is a
 * rest day, the holiday and the leave. Recorded days keep their own copy.
 */
final readonly class DaySchedule
{
    public function __construct(
        public ?int $shiftId = null,
        public ?string $shiftName = null,
        public ?string $startsAt = null,
        public ?string $endsAt = null,
        public int $breakMinutes = 0,
        public int $graceMinutes = 0,
        public bool $isRestDay = false,
        public ?string $holidayName = null,
        public ?HolidayType $holidayType = null,
        public ?string $leaveName = null,
        public bool $isHalfDayLeave = false,
    ) {}

    public static function plan(
        string $date,
        ?WorkShift $shift,
        ?Holiday $holiday,
        ?string $leaveName = null,
        bool $isHalfDayLeave = false,
    ): self {
        return new self(
            shiftId: $shift?->id,
            shiftName: $shift?->name,
            startsAt: $shift?->starts_at,
            endsAt: $shift?->ends_at,
            breakMinutes: $shift->break_minutes ?? 0,
            graceMinutes: $shift->grace_minutes ?? 0,
            // Without a shift there is no telling which days are rest days.
            isRestDay: $shift !== null && ! in_array(CarbonImmutable::parse($date)->dayOfWeekIso, $shift->work_days),
            holidayName: $holiday?->name,
            holidayType: $holiday?->type,
            leaveName: $leaveName,
            isHalfDayLeave: $isHalfDayLeave,
        );
    }

    public static function recorded(AttendanceRecord $record): self
    {
        return new self(
            shiftId: $record->work_shift_id,
            shiftName: $record->shift_name,
            startsAt: $record->shift_starts_at,
            endsAt: $record->shift_ends_at,
            breakMinutes: $record->shift_break_minutes ?? 0,
            graceMinutes: $record->shift_grace_minutes ?? 0,
            isRestDay: $record->is_rest_day,
            holidayName: $record->holiday_name,
            holidayType: $record->holiday_type,
            leaveName: $record->leave_name,
            isHalfDayLeave: $record->is_half_day_leave,
        );
    }

    public function hasShift(): bool
    {
        return $this->startsAt !== null && $this->endsAt !== null;
    }

    /**
     * Determine if the employee was not expected to work. Late and undertime
     * do not apply on such a day.
     */
    public function isDayOff(): bool
    {
        return $this->isRestDay || $this->holidayType?->isNonWorking() === true;
    }

    /**
     * Determine if both give the same results. A shift that was only renamed
     * makes no difference.
     */
    public function matches(self $other): bool
    {
        return $this->resultFields() === $other->resultFields();
    }

    /**
     * @return list<mixed>
     */
    private function resultFields(): array
    {
        return [
            $this->startsAt, $this->endsAt, $this->breakMinutes, $this->graceMinutes, $this->isRestDay,
            $this->holidayType, $this->leaveName !== null, $this->isHalfDayLeave,
        ];
    }

    /**
     * Get the columns that keep this schedule with a record.
     *
     * @return array<string, mixed>
     */
    public function toColumns(): array
    {
        return [
            'work_shift_id' => $this->shiftId,
            'shift_name' => $this->shiftName,
            'shift_starts_at' => $this->startsAt,
            'shift_ends_at' => $this->endsAt,
            'shift_break_minutes' => $this->hasShift() ? $this->breakMinutes : null,
            'shift_grace_minutes' => $this->hasShift() ? $this->graceMinutes : null,
            'is_rest_day' => $this->isRestDay,
            'holiday_name' => $this->holidayName,
            'holiday_type' => $this->holidayType,
            'leave_name' => $this->leaveName,
            'is_half_day_leave' => $this->isHalfDayLeave,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'shift' => $this->hasShift() ? [
                'name' => $this->shiftName,
                'starts_at' => $this->startsAt,
                'ends_at' => $this->endsAt,
                'break_minutes' => $this->breakMinutes,
                'grace_minutes' => $this->graceMinutes,
            ] : null,
            'is_rest_day' => $this->isRestDay,
            'is_day_off' => $this->isDayOff(),
            'holiday' => $this->holidayType === null ? null : [
                'name' => $this->holidayName,
                'label' => $this->holidayType->label(),
            ],
            'leave' => $this->leaveName,
            'is_half_day_leave' => $this->isHalfDayLeave,
        ];
    }
}
