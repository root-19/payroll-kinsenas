<?php

namespace App\Support\Payroll;

/**
 * What payroll needs to know about one employee on one day.
 */
final readonly class PayDay
{
    public const string WORKED = 'worked';

    public const string ABSENT = 'absent';

    // A workday without complete attendance and without an answer yet.
    public const string UNRECORDED = 'unrecorded';

    // No work on a rest day or holiday.
    public const string OFF = 'off';

    /**
     * @param  string  $kind  A key of the premium table: ordinary, special, double_special, regular or double_regular
     * @param  int  $worked  Minutes without overtime
     * @param  int  $shift  Paid minutes of the shift
     * @param  int  $overtime  Approved minutes
     * @param  int  $night  Minutes of $worked between 10 PM and 6 AM
     * @param  int  $overtimeNight  Minutes of $overtime between 10 PM and 6 AM
     * @param  numeric-string  $paidLeave  0, 0.5 or 1 day
     * @param  numeric-string  $unpaidLeave
     * @param  bool  $holidayPay  Whether a regular holiday without work is paid
     * @param  bool  $assumed  Counted as worked or absent because the owner chose so
     */
    public function __construct(
        public string $date,
        public string $state,
        public string $kind = 'ordinary',
        public bool $rest = false,
        public int $worked = 0,
        public int $shift = 480,
        public int $late = 0,
        public int $undertime = 0,
        public int $overtime = 0,
        public int $night = 0,
        public int $overtimeNight = 0,
        public string $paidLeave = '0',
        public string $unpaidLeave = '0',
        public bool $holidayPay = true,
        public ?string $holiday = null,
        public ?string $leave = null,
        public bool $assumed = false,
    ) {}

    public function isWorkday(): bool
    {
        return ! $this->rest && $this->kind === 'ordinary';
    }

    /**
     * Get the part of the day that is not leave.
     *
     * @return numeric-string
     */
    public function workShare(): string
    {
        return Money::atLeastZero(bcsub(bcsub('1', $this->paidLeave, 2), $this->unpaidLeave, 2));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn (mixed $value) => ! in_array($value, [null, false, 0, '0'], true))
            + ['holidayPay' => $this->holidayPay];
    }
}
