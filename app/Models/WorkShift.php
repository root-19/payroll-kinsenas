<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use Database\Factories\WorkShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $starts_at
 * @property string $ends_at
 * @property int $break_minutes
 * @property int $grace_minutes
 * @property list<int> $work_days
 * @property bool $is_active
 * @property string|null $preset_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'starts_at', 'ends_at', 'break_minutes', 'grace_minutes', 'work_days', 'is_active'])]
class WorkShift extends Model
{
    /** @use HasFactory<WorkShiftFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'break_minutes' => 'integer',
            'grace_minutes' => 'integer',
            'work_days' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the length in minutes from start to end. A shift that ends at or
     * before its start time ends on the next day.
     */
    public static function lengthInMinutes(string $startsAt, string $endsAt): int
    {
        [$startHour, $startMinute] = array_map(intval(...), explode(':', $startsAt));
        [$endHour, $endMinute] = array_map(intval(...), explode(':', $endsAt));

        $minutes = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);

        return $minutes > 0 ? $minutes : $minutes + 24 * 60;
    }

    public function isOvernight(): bool
    {
        return $this->ends_at <= $this->starts_at;
    }

    /**
     * Get the paid minutes per day: the shift length without the unpaid break.
     */
    public function paidMinutes(): int
    {
        return self::lengthInMinutes($this->starts_at, $this->ends_at) - $this->break_minutes;
    }

    /**
     * MySQL returns times with seconds; the app works in HH:MM.
     *
     * @return Attribute<string, string>
     */
    protected function startsAt(): Attribute
    {
        return Attribute::get(fn (string $value) => substr($value, 0, 5));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function endsAt(): Attribute
    {
        return Attribute::get(fn (string $value) => substr($value, 0, 5));
    }
}
