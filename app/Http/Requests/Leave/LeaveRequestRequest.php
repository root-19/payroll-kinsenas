<?php

namespace App\Http\Requests\Leave;

use App\Enums\HalfDay;
use App\Http\Requests\Company\CompanyRequest;
use App\Models\Employee;
use App\Models\LeaveType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A new leave request, also used by the preview that counts its days.
 */
class LeaveRequestRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $date = ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before:'.now()->addYears(3)->toDateString()];

        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')
                ->where('company_id', $this->company()->id)->whereNull('deleted_at')],
            'leave_type_id' => ['required', 'integer', $this->activeInCompany('leave_types')],
            'start_date' => $date,
            'end_date' => [...$date, 'after_or_equal:start_date'],
            'half_day' => ['nullable', Rule::enum(HalfDay::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
            // PHP accepts uploads up to 2 MB by default, so stay below that.
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:1536'],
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
            'employee_id.*' => 'Choose an employee.',
            'leave_type_id.*' => 'Choose a leave type.',
            'start_date.required' => 'Enter the first day.',
            'start_date.*' => 'Check this date.',
            'end_date.required' => 'Enter the last day.',
            'end_date.after_or_equal' => 'The last day cannot be before the first day.',
            'end_date.*' => 'Check this date.',
            'attachment.uploaded' => 'The file did not upload. Use a file of 1.5 MB or less.',
            'attachment.max' => 'Use a file of 1.5 MB or less.',
            'attachment.*' => 'Use a PDF, JPG, PNG or WebP file.',
        ];
    }

    public function employee(): Employee
    {
        return $this->company()->employees()->findOrFail($this->integer('employee_id'));
    }

    public function leaveType(): LeaveType
    {
        return $this->company()->leaveTypes()->findOrFail($this->integer('leave_type_id'));
    }

    public function halfDay(): ?HalfDay
    {
        return $this->enum('half_day', HalfDay::class);
    }
}
