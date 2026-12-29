<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use App\Enums\PayFrequency;
use Database\Factories\PayrollScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property PayFrequency $frequency
 * @property int|null $first_cutoff_day
 * @property int|null $first_pay_day
 * @property int|null $second_cutoff_day
 * @property int|null $second_pay_day
 * @property int|null $cutoff_weekday
 * @property int|null $pay_weekday
 * @property bool $move_payday_earlier
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['frequency', 'first_cutoff_day', 'first_pay_day', 'second_cutoff_day', 'second_pay_day', 'cutoff_weekday', 'pay_weekday', 'move_payday_earlier'])]
class PayrollSchedule extends Model
{
    /** @use HasFactory<PayrollScheduleFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges;

    /**
     * Day of the month that stands for the last day, however long the month.
     */
    public const int LAST_DAY = 31;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frequency' => PayFrequency::class,
            'first_cutoff_day' => 'integer',
            'first_pay_day' => 'integer',
            'second_cutoff_day' => 'integer',
            'second_pay_day' => 'integer',
            'cutoff_weekday' => 'integer',
            'pay_weekday' => 'integer',
            'move_payday_earlier' => 'boolean',
        ];
    }

    /**
     * Get the schedule offered before a company saves its own: cut-offs and
     * paydays on the 15th and the last day of the month.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'frequency' => PayFrequency::SemiMonthly->value,
            'first_cutoff_day' => 15,
            'first_pay_day' => 15,
            'second_cutoff_day' => self::LAST_DAY,
            'second_pay_day' => self::LAST_DAY,
            'cutoff_weekday' => 5,
            'pay_weekday' => 5,
            'move_payday_earlier' => true,
        ];
    }
}
