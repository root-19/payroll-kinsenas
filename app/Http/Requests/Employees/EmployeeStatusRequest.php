<?php

namespace App\Http\Requests\Employees;

use App\Http\Requests\Company\CompanyRequest;
use App\Models\Employee;
use App\Support\EmployeeRules;
use Illuminate\Contracts\Validation\ValidationRule;

class EmployeeStatusRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        return EmployeeRules::statusRules($employee->date_hired->toDateString());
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
