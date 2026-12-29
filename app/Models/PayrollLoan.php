<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\LoanType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money to collect from an employee. The balance changes only together with a
 * ledger entry: see LoanLedger.
 *
 * @property int $id
 * @property int $employee_id
 * @property LoanType $type
 * @property string|null $label
 * @property numeric-string $amount
 * @property numeric-string $amortization
 * @property numeric-string $balance
 * @property string $starts_on Y-m-d
 * @property bool $is_paused
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'type', 'label', 'amount', 'amortization', 'starts_on', 'is_paused'])]
class PayrollLoan extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LoanType::class, 'amount' => 'decimal:2', 'amortization' => 'decimal:2',
            'balance' => 'decimal:2', 'is_paused' => 'boolean',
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
     * @return HasMany<PayrollLoanEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(PayrollLoanEntry::class);
    }

    public function name(): string
    {
        return $this->label ?? $this->type->label();
    }

    /**
     * @return 'paid'|'paused'|'active'
     */
    public function state(): string
    {
        return match (true) {
            bccomp($this->balance, '0', 2) <= 0 => 'paid',
            $this->is_paused => 'paused',
            default => 'active',
        };
    }
}
