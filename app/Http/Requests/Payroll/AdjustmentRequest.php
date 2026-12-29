<?php

namespace App\Http\Requests\Payroll;

use App\Enums\AdjustmentKind;
use App\Enums\TaxTreatment;
use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Validation\Rule;

class AdjustmentRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        $this->stripThousandsSeparators('amount');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $kind = AdjustmentKind::tryFrom($this->string('kind')->toString());
        $hasAmount = ! in_array($kind, [AdjustmentKind::DeferLoan, AdjustmentKind::DeferContributions], true);

        return [
            'kind' => ['required', Rule::enum(AdjustmentKind::class)],
            'label' => [Rule::requiredIf(in_array($kind, [AdjustmentKind::Earning, AdjustmentKind::Deduction], true)), 'nullable', 'string', 'max:100'],
            'amount' => [Rule::requiredIf($hasAmount), 'nullable', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'tax_treatment' => [Rule::requiredIf($kind === AdjustmentKind::Earning), 'nullable', Rule::enum(TaxTreatment::class)],
            'payroll_loan_id' => [Rule::requiredIf($kind === AdjustmentKind::DeferLoan), 'nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['label' => 'name', 'tax_treatment' => 'tax'];
    }
}
