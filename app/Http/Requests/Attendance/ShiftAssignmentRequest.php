<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Company\CompanyRequest;
use App\Support\PayPeriods;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ShiftAssignmentRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = PayPeriods::today();

        return [
            'target' => ['required', Rule::in(['selected', 'unassigned', 'department', 'all'])],
            'employee_ids' => ['exclude_unless:target,selected', 'required', 'array', 'max:2000'],
            'employee_ids.*' => ['integer'],
            'department_id' => [
                'exclude_unless:target,department', 'required',
                Rule::exists('departments', 'id')->where('company_id', $this->company()->id),
            ],
            'work_shift_id' => ['required', $this->activeInCompany('work_shifts')],
            'starts_on' => [
                'bail', 'required', 'date_format:Y-m-d',
                'after_or_equal:'.$today->subYear()->toDateString(), 'before_or_equal:'.$today->addYear()->toDateString(),
            ],
            'ends_on' => [
                'bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on',
                'before_or_equal:'.$today->addYears(2)->toDateString(),
            ],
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
            'employee_ids.required' => __('Select at least one employee.'),
            'department_id.required' => __('Choose a department.'),
            'work_shift_id.required' => __('Choose a shift.'),
            'work_shift_id.exists' => __('Choose an active shift.'),
            'starts_on.required' => __('Enter the first day.'),
            'starts_on.after_or_equal' => __('The first day can be up to a year ago.'),
            'starts_on.before_or_equal' => __('The first day can be up to a year ahead.'),
            'ends_on.after_or_equal' => __('The last day cannot be before the first day.'),
            'ends_on.before_or_equal' => __('The last day can be up to two years ahead.'),
        ];
    }
}
