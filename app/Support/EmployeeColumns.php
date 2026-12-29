<?php

namespace App\Support;

/**
 * Spreadsheet columns, the same for the import template and the export, so an
 * export can be corrected and imported again.
 */
final class EmployeeColumns
{
    public const array REQUIRED = [
        'employee_number', 'first_name', 'last_name', 'date_hired', 'employment_status', 'salary_type', 'basic_pay',
    ];

    public const array GENERAL = [
        'employee_number' => 'Employee ID',
        'first_name' => 'First Name',
        'middle_name' => 'Middle Name',
        'last_name' => 'Last Name',
        'suffix' => 'Suffix',
        'date_hired' => 'Date Hired',
        'employment_status' => 'Employment Status',
        'regularized_on' => 'Regularized On',
        'status' => 'Employee Status',
        'end_date' => 'End Date',
        'department' => 'Department',
        'position' => 'Position',
        'email' => 'Email',
        'phone' => 'Phone',
        'address' => 'Address',
        'city' => 'City',
        'province' => 'Province',
        'zip_code' => 'ZIP Code',
    ];

    /**
     * Left out of an export unless asked for.
     */
    public const array PRIVATE = [
        'salary_type' => 'Salary Type',
        'basic_pay' => 'Basic Salary',
        'work_days_per_year' => 'Paid Days Per Year',
        'tin' => 'TIN',
        'sss_number' => 'SSS Number',
        'philhealth_number' => 'PhilHealth Number',
        'pagibig_number' => 'Pag-IBIG Number',
        'bank_name' => 'Bank Name',
        'bank_account_name' => 'Bank Account Name',
        'bank_account_number' => 'Bank Account Number',
    ];

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [...self::GENERAL, ...self::PRIVATE];
    }
}
