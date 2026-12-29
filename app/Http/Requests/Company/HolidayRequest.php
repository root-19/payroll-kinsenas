<?php

namespace App\Http\Requests\Company;

use App\Enums\HolidayType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class HolidayRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:150',
                $this->uniqueInCompany('holidays', 'name', 'holiday')
                    ->where('date', $this->string('date')->toString()),
            ],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'type' => ['required', Rule::enum(HolidayType::class)],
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
            'name.required' => 'Enter the holiday name.',
            'name.unique' => 'This holiday is already on that date.',
            'date.required' => 'Choose a date.',
            'date.*' => 'Enter a valid date.',
            'type.required' => 'Choose the holiday type.',
        ];
    }
}
