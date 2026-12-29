<?php

namespace App\Http\Requests\Company;

use App\Enums\FirstYearLeave;
use App\Enums\LeaveBasis;
use App\Enums\LeaveEligibility;
use App\Enums\UnusedLeave;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class LeaveTypeRequest extends CompanyRequest
{
    /**
     * Clear the settings that do not apply, such as a carry-over limit on
     * leave that is converted to cash.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('balance_basis')) {
            return;
        }

        if ($this->input('balance_basis') !== LeaveBasis::Yearly->value) {
            $this->merge([
                'eligibility' => LeaveEligibility::Everyone->value,
                'first_year' => FirstYearLeave::Full->value,
                'unused_policy' => UnusedLeave::Forfeit->value,
            ]);
        }

        if ($this->input('balance_basis') === LeaveBasis::None->value) {
            $this->merge(['days_per_year' => '0']);
        }

        if ($this->input('eligibility') !== LeaveEligibility::Months->value) {
            $this->merge(['eligibility_months' => null]);
        }

        if ($this->input('unused_policy') !== UnusedLeave::Carry->value) {
            $this->merge(['carry_max_days' => null, 'carry_expires' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueInCompany('leave_types', 'name', 'leave_type')],
            'code' => ['required', 'string', 'max:20', $this->uniqueInCompany('leave_types', 'code', 'leave_type')],
            'days_per_year' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:366'],
            'balance_basis' => ['sometimes', 'required', Rule::enum(LeaveBasis::class)],
            'counts_calendar_days' => ['sometimes', 'required', 'boolean'],
            'eligibility' => ['sometimes', 'required', Rule::enum(LeaveEligibility::class)],
            'eligibility_months' => ['nullable', 'required_if:eligibility,months', 'integer', 'between:1,60'],
            'first_year' => ['sometimes', 'required', Rule::enum(FirstYearLeave::class)],
            'unused_policy' => ['sometimes', 'required', Rule::enum(UnusedLeave::class)],
            'carry_max_days' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:366'],
            // MM-DD of any year, so not February 29.
            'carry_expires' => ['nullable', 'string', 'date_format:m-d', 'not_in:02-29'],
            'is_paid' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'name.required' => 'Enter a leave name.',
            'name.unique' => 'You already have a leave type with this name.',
            'code.required' => 'Enter a short code, such as VL.',
            'code.unique' => 'Another leave type uses this code.',
            'days_per_year.required' => 'Enter the number of days, or 0.',
            'days_per_year.max' => 'Use 366 days or less.',
            'eligibility_months.*' => 'Enter 1 to 60 months.',
            'carry_max_days.*' => 'Enter more than 0 days, or leave this empty.',
            'carry_expires.*' => 'Choose a month and day.',
        ];
    }
}
