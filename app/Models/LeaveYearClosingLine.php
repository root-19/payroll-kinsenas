<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\UnusedLeave;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What happened to one person's unused days when a year was closed.
 *
 * @property int $id
 * @property int $leave_year_closing_id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property numeric-string $unused_days
 * @property numeric-string $carried_days
 * @property numeric-string $cash_days
 * @property numeric-string $forfeited_days
 * @property UnusedLeave $policy
 * @property bool $was_edited
 * @property Carbon|null $cash_paid_at
 * @property-read Employee $employee
 * @property-read LeaveType $leaveType
 * @property-read LeaveYearClosing $closing
 */
#[Fillable([
    'company_id', 'employee_id', 'leave_type_id', 'unused_days', 'carried_days', 'cash_days', 'forfeited_days',
    'policy', 'was_edited',
])]
class LeaveYearClosingLine extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unused_days' => 'decimal:2',
            'carried_days' => 'decimal:2',
            'cash_days' => 'decimal:2',
            'forfeited_days' => 'decimal:2',
            'policy' => UnusedLeave::class,
            'was_edited' => 'boolean',
            'cash_paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return BelongsTo<LeaveYearClosing, $this>
     */
    public function closing(): BelongsTo
    {
        return $this->belongsTo(LeaveYearClosing::class, 'leave_year_closing_id');
    }
}
