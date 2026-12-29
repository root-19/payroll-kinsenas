<?php

namespace App\Http\Requests\Company;

use App\Models\WorkShift;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WorkShiftRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueInCompany('work_shifts', 'name', 'work_shift')],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'break_minutes' => ['required', 'integer', 'min:0', $this->shorterThanShift()],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'work_days' => ['required', 'array', 'min:1', 'max:7'],
            'work_days.*' => ['integer', 'distinct', 'between:1,7'],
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
            'name.required' => 'Enter a shift name, such as Day shift.',
            'name.unique' => 'You already have a shift with this name.',
            'starts_at.required' => 'Enter the start time.',
            'ends_at.required' => 'Enter the end time.',
            'ends_at.different' => 'The end time must differ from the start time.',
            'break_minutes.required' => 'Enter the unpaid break in minutes, or 0.',
            'grace_minutes.required' => 'Enter the grace period in minutes, or 0.',
            'grace_minutes.max' => 'Use a grace period of 120 minutes or less.',
            'work_days.required' => 'Choose at least one work day.',
        ];
    }

    private function shorterThanShift(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $startsAt = $this->string('starts_at')->toString();
            $endsAt = $this->string('ends_at')->toString();

            if (preg_match('/^\d{2}:\d{2}$/', $startsAt) !== 1 || preg_match('/^\d{2}:\d{2}$/', $endsAt) !== 1) {
                return;
            }

            if ((int) $value >= WorkShift::lengthInMinutes($startsAt, $endsAt)) {
                $fail('The break must be shorter than the shift.');
            }
        };
    }
}
