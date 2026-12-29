<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\PunchAction;
use App\Enums\PunchNote;
use App\Enums\PunchPlace;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One time in or time out from the portal. Written by
 * App\Support\TimeClock\PunchClock only. Afterwards it can only be reviewed.
 *
 * @property int $id
 * @property int $employee_id
 * @property PunchAction $action
 * @property CarbonImmutable $punched_at UTC
 * @property string $work_date Y-m-d
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int|null $accuracy_m
 * @property int|null $distance_m
 * @property int|null $work_site_id
 * @property string|null $site_name
 * @property string|null $ip_address
 * @property PunchPlace $place
 * @property bool $is_applied
 * @property PunchNote|null $note
 * @property bool $is_flagged
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $reviewed_by
 * @property string $challenge_hash
 * @property-read Employee $employee
 * @property-read User|null $reviewer
 */
#[Fillable([
    'company_id', 'employee_id', 'action', 'punched_at', 'work_date', 'latitude', 'longitude', 'accuracy_m', 'distance_m',
    'work_site_id', 'site_name', 'ip_address', 'place', 'is_applied', 'note', 'is_flagged', 'challenge_hash',
])]
class ClockPunch extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (ClockPunch $punch): void {
            if (array_diff(array_keys($punch->getDirty()), ['reviewed_at', 'reviewed_by']) !== []) {
                throw new LogicException('A punch cannot be changed.');
            }
        });
        static::deleting(fn () => throw new LogicException('A punch cannot be deleted.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => PunchAction::class,
            'punched_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'place' => PunchPlace::class,
            'is_applied' => 'boolean',
            'note' => PunchNote::class,
            'is_flagged' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Also found after the employee was deleted, because the punch stays.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function localTime(): CarbonImmutable
    {
        return $this->punched_at->timezone(PayPeriods::TIMEZONE);
    }
}
