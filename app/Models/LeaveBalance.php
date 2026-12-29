<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The days an employee gets of one leave type in one year. Used and pending
 * days come from the requests, see App\Support\Leave\LeaveBalances.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property int $year
 * @property numeric-string|null $entitlement Null until the year is set up
 * @property numeric-string $carried_days
 * @property string|null $carried_expires_on Y-m-d
 */
#[Fillable(['company_id', 'employee_id', 'leave_type_id', 'year', 'entitlement', 'carried_days', 'carried_expires_on'])]
class LeaveBalance extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['year' => 'integer', 'entitlement' => 'decimal:2', 'carried_days' => 'decimal:2'];
    }

    /**
     * @return HasMany<LeaveAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(LeaveAdjustment::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
