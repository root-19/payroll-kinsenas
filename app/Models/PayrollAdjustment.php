<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\AdjustmentKind;
use App\Enums\TaxTreatment;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $payroll_run_id
 * @property int $employee_id
 * @property AdjustmentKind $kind
 * @property string|null $label
 * @property numeric-string $amount
 * @property TaxTreatment|null $tax_treatment
 * @property int|null $payroll_loan_id
 */
class PayrollAdjustment extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AdjustmentKind::class, 'amount' => 'decimal:2', 'tax_treatment' => TaxTreatment::class];
    }
}
