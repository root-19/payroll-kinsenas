<?php

namespace App\Support\Leave;

/**
 * The days a leave uses, and the ones it skips.
 */
final readonly class LeaveCount
{
    /**
     * @param  array<string, float>  $days  1 or 0.5 by date (Y-m-d)
     * @param  list<array{date: string, reason: string}>  $skipped
     */
    public function __construct(
        public array $days,
        public array $skipped,
        public ?string $note = null,
    ) {}

    public function total(): float
    {
        return array_sum($this->days);
    }

    /**
     * @return array<int, array<string, float>> Days by year, then by date
     */
    public function byYear(): array
    {
        $years = [];

        foreach ($this->days as $date => $days) {
            $years[(int) substr($date, 0, 4)][$date] = $days;
        }

        return $years;
    }
}
