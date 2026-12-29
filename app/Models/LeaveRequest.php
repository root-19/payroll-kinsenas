<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\HalfDay;
use App\Enums\LeaveStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property string $start_date Y-m-d
 * @property string $end_date Y-m-d
 * @property HalfDay|null $half_day
 * @property numeric-string $days
 * @property bool $is_paid
 * @property string|null $reason
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property LeaveStatus $status
 * @property bool $is_over_balance
 * @property int|null $filed_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property-read Employee $employee
 * @property-read LeaveType $leaveType
 * @property-read User|null $filer
 * @property-read User|null $decider
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['company_id', 'employee_id', 'leave_type_id', 'start_date', 'end_date', 'half_day', 'days', 'is_paid', 'reason', 'filed_by'])]
#[Hidden(['reason', 'attachment_path', 'attachment_name', 'decision_note'])]
class LeaveRequest extends Model
{
    use BelongsToCompany;

    /**
     * Attachments are private files, sent through the leave.requests.attachment route.
     */
    public const string ATTACHMENT_DISK = 'local';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending', 'is_over_balance' => false];

    public static function attachmentFolder(int $employeeId): string
    {
        return "leave-attachments/{$employeeId}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'half_day' => HalfDay::class,
            'days' => 'decimal:2',
            'is_paid' => 'boolean',
            'status' => LeaveStatus::class,
            'is_over_balance' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Deleted employees keep their requests, so show their name.
     *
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
     * @return HasMany<LeaveRequestDay, $this>
     */
    public function requestDays(): HasMany
    {
        return $this->hasMany(LeaveRequestDay::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function filer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Keep the requests that hold days: pending and approved.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeHolding(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('status'), LeaveStatus::HOLDING);
    }

    /**
     * Keep the requests that touch a period.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeDuring(Builder $query, string $start, string $end): void
    {
        $query->where('start_date', '<=', $end)->where('end_date', '>=', $start);
    }
}
