<?php

namespace App\Support\Attendance;

/**
 * The results of one recorded day.
 */
final readonly class AttendanceMinutes
{
    /**
     * @param  int  $worked  Without overtime, which counts once it is approved
     * @param  bool  $isIncomplete  Time in or time out is missing
     */
    public function __construct(
        public int $worked = 0,
        public int $break = 0,
        public int $late = 0,
        public int $undertime = 0,
        public int $overtime = 0,
        public bool $isIncomplete = false,
    ) {}

    /**
     * @return array{worked_minutes: int, break_minutes: int, late_minutes: int, undertime_minutes: int, overtime_minutes: int}
     */
    public function toColumns(): array
    {
        return [
            'worked_minutes' => $this->worked,
            'break_minutes' => $this->break,
            'late_minutes' => $this->late,
            'undertime_minutes' => $this->undertime,
            'overtime_minutes' => $this->overtime,
        ];
    }
}
