<?php

namespace App\Http\Requests\Employees;

use App\Http\Requests\Company\CompanyRequest;
use App\Support\EmployeeRules;
use Illuminate\Contracts\Validation\ValidationRule;

class WorkDaysRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['work_days_per_year' => EmployeeRules::workDaysRules('required')];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return EmployeeRules::messages();
    }
}
