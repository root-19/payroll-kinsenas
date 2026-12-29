<?php

namespace App\Http\Requests\Company;

use Illuminate\Contracts\Validation\ValidationRule;

class SalaryGradeRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        $this->stripThousandsSeparators('min_monthly_pay', 'max_monthly_pay');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueInCompany('salary_grades', 'name', 'salary_grade')],
            'code' => ['nullable', 'string', 'max:20', $this->uniqueInCompany('salary_grades', 'code', 'salary_grade')],
            'min_monthly_pay' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'max_monthly_pay' => ['required', 'numeric', 'decimal:0,2', 'gte:min_monthly_pay', 'max:9999999.99'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter a grade name, such as Grade 1.',
            'name.unique' => 'You already have a salary grade with this name.',
            'code.unique' => 'Another salary grade uses this code.',
            'min_monthly_pay.required' => 'Enter the lowest monthly pay for this grade.',
            'max_monthly_pay.required' => 'Enter the highest monthly pay for this grade.',
            'max_monthly_pay.gte' => 'The maximum must be the same as or higher than the minimum.',
            '*.numeric' => 'Enter an amount in pesos, such as 25000 or 25,000.50.',
            '*.decimal' => 'Use at most 2 decimal places.',
            '*.max' => 'This amount is too high.',
        ];
    }
}
