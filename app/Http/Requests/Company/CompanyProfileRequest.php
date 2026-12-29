<?php

namespace App\Http\Requests\Company;

use App\Enums\BusinessType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyProfileRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'business_type' => ['nullable', Rule::enum(BusinessType::class)],
            'tin' => ['nullable', 'string', 'max:25', $this->digits('TIN', 9, 14)],
            'sss_number' => ['nullable', 'string', 'max:25', $this->digits('SSS number', 10, 13)],
            'philhealth_number' => ['nullable', 'string', 'max:25', $this->digits('PhilHealth number', 11, 14)],
            'pagibig_number' => ['nullable', 'string', 'max:25', $this->digits('Pag-IBIG number', 10, 14)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'zip_code' => ['nullable', 'digits:4'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            // PHP accepts uploads up to 2 MB by default, so stay below that.
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'remove_logo' => ['boolean'],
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
            'name.required' => 'Enter the registered company name.',
            'zip_code.digits' => 'A ZIP code has 4 digits.',
            'phone.regex' => 'Use 7 or more digits. Spaces, dashes, brackets and + are fine.',
            'logo.uploaded' => 'The logo did not upload. Use a file of 1 MB or less.',
            'logo.image' => 'Use a JPG, PNG or WebP image.',
            'logo.mimes' => 'Use a JPG, PNG or WebP image.',
            'logo.max' => 'Use a logo of 1 MB or less.',
            'logo.dimensions' => 'Use a logo of at most 4000 by 4000 pixels.',
        ];
    }

    /**
     * Check only the number of digits. Agencies print these numbers with and
     * without dashes and branch codes.
     */
    private function digits(string $label, int $min, int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($label, $min, $max): void {
            $value = is_string($value) ? $value : '';
            $digits = strlen((string) preg_replace('/\D/', '', $value));

            if (preg_match('/^[\d\s-]+$/', $value) !== 1 || $digits < $min || $digits > $max) {
                $fail("Check the {$label}. It should have {$min} to {$max} digits, with or without dashes.");
            }
        };
    }
}
