<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\ContributionTiming;
use App\Enums\PayFrequency;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One payroll of the company. Its figures change only through PayrollRuns.
 *
 * @property int $id
 * @property PayrollRunType $type
 * @property PayFrequency $frequency
 * @property string $period_start Y-m-d
 * @property string $period_end
 * @property string $payday
 * @property string $contribution_month YYYY-MM
 * @property int $month_position
 * @property int $month_periods
 * @property ContributionTiming $contribution_timing
 * @property PayrollStatus $status
 * @property string|null $unrecorded_as worked, absent or null until chosen
 * @property bool $includes_leave_cash
 * @property int $headcount
 * @property int $unrecorded_days
 * @property int $warning_count
 * @property int $negative_count
 * @property numeric-string $gross
 * @property numeric-string $deductions
 * @property numeric-string $net
 * @property numeric-string $employer_contributions
 * @property string|null $fingerprint
 * @property array<string, mixed>|null $company_snapshot
 * @property Carbon|null $computed_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $paid_at
 */
class PayrollRun extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PayrollRunType::class, 'frequency' => PayFrequency::class, 'status' => PayrollStatus::class,
            'contribution_timing' => ContributionTiming::class, 'includes_leave_cash' => 'boolean',
            'gross' => 'decimal:2', 'deductions' => 'decimal:2', 'net' => 'decimal:2', 'employer_contributions' => 'decimal:2',
            'company_snapshot' => 'array', 'computed_at' => 'datetime', 'submitted_at' => 'datetime',
            'approved_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLocked(Builder $query): void
    {
        $query->whereIn('status', PayrollStatus::locked());
    }

    /**
     * @return HasMany<PayrollItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    /**
     * @return HasMany<PayrollAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * @return HasMany<PayrollRunEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PayrollRunEvent::class);
    }

    public function year(): int
    {
        return (int) substr($this->period_end, 0, 4);
    }
}
