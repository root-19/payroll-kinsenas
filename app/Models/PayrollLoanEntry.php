<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a loan's ledger.
 *
 * @property int $id
 * @property int $payroll_loan_id
 * @property int|null $payroll_run_id
 * @property string $kind deduction, reversal or payment
 * @property string $entry_date Y-m-d
 * @property numeric-string $amount Positive lowers the balance
 * @property numeric-string $balance_after
 * @property string|null $note
 */
class PayrollLoanEntry extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<PayrollLoan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(PayrollLoan::class, 'payroll_loan_id');
    }
}
