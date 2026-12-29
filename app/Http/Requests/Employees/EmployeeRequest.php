<?php

namespace App\Http\Requests\Employees;

use App\Http\Requests\Company\CompanyRequest;
use App\Models\Employee;
use App\Support\EmployeeRules;
use Illuminate\Contracts\Validation\ValidationRule;

class EmployeeRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        $this->stripThousandsSeparators('basic_pay');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');
        $rules = EmployeeRules::rules();

        return [
            ...$rules,
            'employee_number' => [...$rules['employee_number'], $this->uniqueInCompany('employees', 'employee_number', 'employee')],
            'department_id' => ['nullable', 'integer', $this->activeInCompany('departments', $employee?->department_id)],
            'position_id' => [
                'nullable', 'integer',
                $this->activeInCompany('positions', $employee?->position_id)
                    ->where('department_id', $this->integer('department_id')),
            ],
            // PHP accepts uploads up to 2 MB by default, so stay below that.
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'remove_photo' => ['boolean'],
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
            ...EmployeeRules::messages(),
            'department_id.exists' => 'Choose a department from the list.',
            'position_id.exists' => 'Choose a position in this department.',
        ];
    }

    /**
     * Get the checked input as model attributes. Private numbers that were not
     * sent are left out, so they keep their saved value.
     *
     * @return array<string, mixed>
     */
    public function employeeAttributes(): array
    {
        return EmployeeRules::attributes($this->safe()->except(['photo', 'remove_photo']));
    }
}
