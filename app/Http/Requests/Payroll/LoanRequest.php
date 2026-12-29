<?php

namespace App\Http\Requests\Payroll;

use App\Enums\LoanType;
use App\Http\Requests\Company\CompanyRequest;
use App\Models\PayrollLoan;
use Illuminate\Validation\Rule;

class LoanRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        $this->stripThousandsSeparators('amount', 'amortization');
    }

    /**
     * The employee, type and amount stay as they are once a loan is saved.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $loan = $this->route('payrollLoan');

        return [
            ...$loan instanceof PayrollLoan ? [] : [
                'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('company_id', $this->company()->id)->whereNull('deleted_at')],
                'type' => ['required', Rule::enum(LoanType::class)],
                'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            ],
            'label' => ['nullable', 'string', 'max:100'],
            // Never more than the amount to collect.
            'amortization' => ['required', 'decimal:0,2', 'gt:0', $loan instanceof PayrollLoan ? 'max:'.$loan->amount : 'lte:amount'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'is_paused' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $message = 'The deduction cannot be more than the amount to collect.';

        return ['amortization.lte' => $message, 'amortization.max' => $message];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['employee_id' => 'employee', 'label' => 'name', 'amortization' => 'deduction per payroll', 'starts_on' => 'start date'];
    }
}
