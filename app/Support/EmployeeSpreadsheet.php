<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Models\Company;
use App\Models\Employee;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes the employee export and the import template.
 */
final class EmployeeSpreadsheet
{
    /**
     * Rows with this at the start of the employee ID are never imported.
     */
    public const string EXAMPLE_PREFIX = 'EXAMPLE';

    /**
     * @param  iterable<Employee>  $employees
     */
    public static function export(string $path, string $format, iterable $employees, bool $withPrivate): void
    {
        $columns = $withPrivate ? EmployeeColumns::all() : EmployeeColumns::GENERAL;
        $keys = array_keys($columns);

        $rows = (function () use ($employees, $keys, $format): iterable {
            foreach ($employees as $employee) {
                yield array_map(function (string $column) use ($employee, $format): string|float {
                    $value = self::value($employee, $column);

                    return $format === 'xlsx' && $column === 'basic_pay' ? (float) $value : $value;
                }, $keys);
            }
        })();

        SafeSpreadsheet::write($path, $format, 'Employees', array_values($columns), $rows);
    }

    public static function template(string $path, Company $company): void
    {
        $columns = EmployeeColumns::all();
        $text = new Style(format: '@');

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Employees')->setColumnWidthForRange(20, 1, max(1, count($columns)));
        $writer->addRow(self::textRow(array_values($columns), new Style(fontBold: true)));

        $example = [
            'employee_number' => self::EXAMPLE_PREFIX.'-0001', 'first_name' => 'Maria', 'middle_name' => 'Santos',
            'last_name' => 'Reyes', 'date_hired' => '2026-01-15', 'employment_status' => EmploymentStatus::Regular->label(),
            'regularized_on' => '2026-07-15', 'status' => EmployeeStatus::Active->label(), 'email' => 'maria@example.com', 'phone' => '0917 000 0000',
            'city' => 'Makati', 'province' => 'Metro Manila', 'zip_code' => '1200',
            'salary_type' => SalaryType::Monthly->label(), 'basic_pay' => '25000.00', 'tin' => '000-000-000-000',
            'sss_number' => '00-0000000-0', 'philhealth_number' => '00-000000000-0', 'pagibig_number' => '0000-0000-0000',
        ];
        $writer->addRow(self::textRow(array_map(fn (string $column) => $example[$column] ?? '', array_keys($columns)), $text));

        // Format the empty rows as text. Excel would drop leading zeros from
        // IDs typed into ordinary cells.
        $blank = self::textRow(array_fill(0, count($columns), ''), $text);

        for ($row = 0; $row < EmployeeImport::MAX_ROWS; $row++) {
            $writer->addRow($blank);
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Accepted values')->setColumnWidthForRange(28, 1, 3);
        $writer->addRow(self::textRow(['Column', 'Accepted values', 'Notes'], new Style(fontBold: true)));

        foreach (self::acceptedValues($company) as $row) {
            $writer->addRow(self::textRow($row, $text));
        }

        $writer->close();
    }

    /**
     * @return list<list<string>>
     */
    private static function acceptedValues(Company $company): array
    {
        $labels = fn (array $cases): array => array_map(fn ($case) => $case->label(), $cases);
        $rows = [
            ['Required', implode(', ', array_map(fn (string $key) => EmployeeColumns::all()[$key], EmployeeColumns::REQUIRED)), 'Other columns can stay empty.'],
            ['Example row', '', 'Employee IDs that start with '.self::EXAMPLE_PREFIX.' are skipped.'],
            ['Dates', 'YYYY-MM-DD or MM/DD/YYYY', 'For example 2026-01-15 or 01/15/2026.'],
            ['Regularized On', '', 'Only for Regular. Used for leave.'],
            ['End Date', '', 'Required for Resigned and Terminated.'],
            ['Paid Days Per Year', '200 to 400', 'Leave empty to use the company setting.'],
        ];

        foreach ([
            'Employment Status' => $labels(EmploymentStatus::cases()),
            'Employee Status' => $labels(EmployeeStatus::cases()),
            'Salary Type' => $labels(SalaryType::cases()),
        ] as $column => $values) {
            foreach ($values as $value) {
                $rows[] = [$column, $value, ''];
            }
        }

        foreach ($company->departments()->where('is_active', true)->orderBy('name')->pluck('name') as $name) {
            $rows[] = ['Department', $name, ''];
        }

        foreach ($company->positions()->where('is_active', true)->with('department:id,name')->orderBy('title')->get() as $position) {
            $rows[] = ['Position', $position->title, 'Department: '.$position->department->name];
        }

        return $rows;
    }

    private static function value(Employee $employee, string $column): string
    {
        return (string) match ($column) {
            'department' => $employee->department?->name,
            'position' => $employee->position?->title,
            'employment_status' => $employee->employment_status->label(),
            'status' => $employee->status->label(),
            'salary_type' => $employee->salary_type->label(),
            'date_hired' => $employee->date_hired->toDateString(),
            'regularized_on' => $employee->regularized_on?->toDateString(),
            'end_date' => $employee->end_date?->toDateString(),
            'tin', 'sss_number', 'philhealth_number', 'pagibig_number' => PrivateNumber::format($column, $employee->{$column}),
            default => $employee->{$column},
        };
    }

    /**
     * @param  array<int, string>  $values
     */
    private static function textRow(array $values, Style $style): Row
    {
        return new Row(array_map(fn (string $value) => new StringCell($value, $style), array_values($values)));
    }
}
