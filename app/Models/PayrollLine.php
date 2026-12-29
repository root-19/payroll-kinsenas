<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\TaxTreatment;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $payroll_item_id
 * @property string $section earning, deduction or contribution
 * @property string $code
 * @property string $label
 * @property string|null $detail
 * @property numeric-string $amount
 * @property TaxTreatment|null $tax_treatment
 * @property int|null $payroll_loan_id
 * @property int|null $leave_year_closing_line_id
 * @property int|null $payroll_adjustment_id
 */
class PayrollLine extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'tax_treatment' => TaxTreatment::class];
    }
}
