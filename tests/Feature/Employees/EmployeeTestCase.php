<?php

namespace Tests\Feature\Employees;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Company\CompanyTestCase;

abstract class EmployeeTestCase extends CompanyTestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function form(array $changes = []): array
    {
        return [
            'employee_number' => 'EMP-0001', 'first_name' => 'Ana', 'last_name' => 'Peña', 'date_hired' => '2025-02-03',
            'employment_status' => 'regular', 'status' => 'active', 'salary_type' => 'monthly', 'basic_pay' => '25,000.50',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['company_id' => $this->company->id, ...$attributes]);
    }

    /**
     * @return array{Department, Position}
     */
    protected function job(string $department = 'Finance', string $position = 'Accountant'): array
    {
        $department = Department::factory()->create(['company_id' => $this->company->id, 'name' => $department]);

        return [$department, Position::factory()->create([
            'company_id' => $this->company->id, 'department_id' => $department->id, 'title' => $position,
        ])];
    }

    /**
     * A real 1 x 1 image, so the tests do not need PHP's GD extension.
     */
    protected function photo(string $name): File
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        ));
    }
}
