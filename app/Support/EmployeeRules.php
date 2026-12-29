<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Rules\PrivateNumberDigits;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Checks shared by the employee form and the import. Checks that need the
 * database (duplicate IDs, departments, positions) are left to each of them.
 */
final class EmployeeRules
{
    /**
     * @return array<string, array<int, ValidationRule|mixed|string>>
     */
    public static function rules(): array
    {
        return [
            // Deleted records keep their ID with a "~" suffix, see Employee.
            'employee_number' => ['required', 'string', 'max:30', 'regex:/^[\pL\pN][\pL\pN _.\/-]*$/u'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'zip_code' => ['nullable', 'digits:4'],
            'date_hired' => ['required', 'date_format:Y-m-d', 'after:1950-01-01', 'before_or_equal:'.now()->addYear()->toDateString()],
            'employment_status' => ['required', Rule::enum(EmploymentStatus::class)],
            'regularized_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_hired', 'before_or_equal:'.now()->addYear()->toDateString()],
            ...self::statusRules(),
            'tin' => ['sometimes', 'nullable', 'string', 'max:30', new PrivateNumberDigits('TIN', 9, 14)],
            'sss_number' => ['sometimes', 'nullable', 'string', 'max:30', new PrivateNumberDigits('SSS number', 10, 10)],
            'philhealth_number' => ['sometimes', 'nullable', 'string', 'max:30', new PrivateNumberDigits('PhilHealth number', 12, 12)],
            'pagibig_number' => ['sometimes', 'nullable', 'string', 'max:30', new PrivateNumberDigits('Pag-IBIG number', 12, 12)],
            'salary_type' => ['required', Rule::enum(SalaryType::class)],
            'basic_pay' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999.99'],
            'work_days_per_year' => self::workDaysRules('nullable'),
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['sometimes', 'nullable', 'string', 'max:30', new PrivateNumberDigits('bank account number', 6, 20)],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function statusRules(string $hiredOn = 'date_hired'): array
    {
        $left = array_map(
            fn (EmployeeStatus $status) => $status->value,
            array_filter(EmployeeStatus::cases(), fn (EmployeeStatus $status) => $status->hasLeft()),
        );

        return [
            'status' => ['required', Rule::enum(EmployeeStatus::class)],
            'end_date' => ['nullable', 'required_if:status,'.implode(',', $left), 'date_format:Y-m-d', 'after_or_equal:'.$hiredOn],
        ];
    }

    /**
     * @return list<string>
     */
    public static function workDaysRules(string $presence): array
    {
        return [$presence, 'numeric', 'decimal:0,1', 'between:200,400'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'employee_number.required' => 'Enter an employee ID.',
            'employee_number.regex' => 'Use letters, numbers, spaces, dashes, dots, slashes or underscores.',
            'employee_number.unique' => 'Another employee already has this ID.',
            'first_name.required' => 'Enter the first name.',
            'last_name.required' => 'Enter the last name.',
            'email.email' => 'Enter a valid email address.',
            'phone.regex' => 'Use 7 or more digits. Spaces, dashes, brackets and + are fine.',
            'zip_code.digits' => 'A ZIP code has 4 digits.',
            'date_hired.required' => 'Enter the date hired.',
            'date_hired.date_format' => 'Enter a valid date.',
            'date_hired.after' => 'Check the year of the date hired.',
            'date_hired.before_or_equal' => 'The date hired can be at most one year from today.',
            'employment_status.required' => 'Choose an employment status.',
            'employment_status.enum' => 'Choose an employment status from the list.',
            'regularized_on.date_format' => 'Enter a valid date.',
            'regularized_on.after_or_equal' => 'This cannot be before the date hired.',
            'regularized_on.before_or_equal' => 'This can be at most one year from today.',
            'status.required' => 'Choose an employee status.',
            'status.enum' => 'Choose an employee status from the list.',
            'end_date.required_if' => 'Enter the last day of work.',
            'end_date.date_format' => 'Enter a valid date.',
            'end_date.after_or_equal' => 'The last day of work cannot be before the date hired.',
            'salary_type.required' => 'Choose a salary type.',
            'salary_type.enum' => 'Choose a salary type from the list.',
            'basic_pay.required' => 'Enter the basic salary.',
            'basic_pay.numeric' => 'Enter an amount, such as 25000.00.',
            'basic_pay.decimal' => 'Use at most 2 decimal places.',
            'basic_pay.gt' => 'The basic salary must be more than zero.',
            'basic_pay.max' => 'The basic salary can be at most 9,999,999.99.',
            'work_days_per_year.required' => 'Enter the paid days per year.',
            'work_days_per_year.numeric' => 'Enter a number, such as 313.',
            'work_days_per_year.decimal' => 'Use at most 1 decimal place.',
            'work_days_per_year.between' => 'Enter a number from 200 to 400.',
            'photo.uploaded' => 'The photo did not upload. Use a file of 1 MB or less.',
            'photo.image' => 'Use a JPG, PNG or WebP image.',
            'photo.mimes' => 'Use a JPG, PNG or WebP image.',
            'photo.max' => 'Use a photo of 1 MB or less.',
            'photo.dimensions' => 'Use a photo of at most 4000 by 4000 pixels.',
        ];
    }

    /**
     * Turn checked input into model attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributes(array $data): array
    {
        foreach (PrivateNumber::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = PrivateNumber::digits($data[$field]);
            }
        }

        if (! EmployeeStatus::from($data['status'])->hasLeft()) {
            $data['end_date'] = null;
        }

        // The status dialog does not send the employment status.
        if (isset($data['employment_status']) && $data['employment_status'] !== EmploymentStatus::Regular->value) {
            $data['regularized_on'] = null;
        }

        return $data;
    }
}
