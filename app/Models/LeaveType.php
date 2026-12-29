<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use App\Concerns\SkipsMissingColumns;
use App\Enums\FirstYearLeave;
use App\Enums\LeaveBasis;
use App\Enums\LeaveEligibility;
use App\Enums\UnusedLeave;
use App\Support\CommonLeaveTypes;
use Database\Factories\LeaveTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property numeric-string $days_per_year
 * @property LeaveBasis|null $balance_basis
 * @property bool|null $counts_calendar_days
 * @property LeaveEligibility|null $eligibility
 * @property int|null $eligibility_months
 * @property FirstYearLeave|null $first_year
 * @property UnusedLeave|null $unused_policy
 * @property numeric-string|null $carry_max_days
 * @property string|null $carry_expires MM-DD
 * @property bool $is_paid
 * @property string|null $notes
 * @property bool $is_active
 * @property string|null $preset_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name', 'code', 'days_per_year', 'balance_basis', 'counts_calendar_days', 'eligibility', 'eligibility_months',
    'first_year', 'unused_policy', 'carry_max_days', 'carry_expires', 'is_paid', 'notes', 'is_active',
])]
class LeaveType extends Model
{
    /** @use HasFactory<LeaveTypeFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges, SkipsMissingColumns;

    protected static function newColumns(): array
    {
        return [
            'balance_basis', 'counts_calendar_days', 'eligibility', 'eligibility_months', 'first_year',
            'unused_policy', 'carry_max_days', 'carry_expires',
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'days_per_year' => 'decimal:2',
            'balance_basis' => LeaveBasis::class,
            'counts_calendar_days' => 'boolean',
            'eligibility' => LeaveEligibility::class,
            'eligibility_months' => 'integer',
            'first_year' => FirstYearLeave::class,
            'unused_policy' => UnusedLeave::class,
            'carry_max_days' => 'decimal:2',
            'is_paid' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function basis(): LeaveBasis
    {
        return $this->balance_basis ?? LeaveBasis::Yearly;
    }

    /**
     * Get the preset key of the law behind this leave, if there is one.
     */
    public function law(): ?string
    {
        return CommonLeaveTypes::law($this->preset_key, $this->name);
    }
}
