<?php

namespace App\Http\Requests\Payroll;

use App\Enums\PayItemKind;
use App\Enums\TaxTreatment;
use App\Http\Requests\Company\CompanyRequest;
use Illuminate\Validation\Rule;

class PayItemRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        $this->stripThousandsSeparators('amount');

        // A one-off has no last day.
        if (! $this->boolean('is_recurring')) {
            $this->merge(['ends_on' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('company_id', $this->company()->id)->whereNull('deleted_at')],
            'kind' => ['required', Rule::enum(PayItemKind::class)],
            'label' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'tax_treatment' => ['required', Rule::enum(TaxTreatment::class)],
            'is_recurring' => ['required', 'boolean'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['employee_id' => 'employee', 'label' => 'name', 'starts_on' => 'date', 'ends_on' => 'last day', 'tax_treatment' => 'tax'];
    }
}
