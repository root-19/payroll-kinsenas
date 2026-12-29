<?php

namespace App\Http\Controllers\Employees;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * The filtered employee list, shared by the page and the export.
 */
trait ListsEmployees
{
    use ListsRecords;

    /**
     * @return array{search: string|null, department: string|null, position: string|null, employment: string|null, status: string}
     */
    protected function employeeFilters(Request $request, Company $company): array
    {
        $status = $this->filter($request, 'status');
        $employment = $this->filter($request, 'employment');
        $department = $this->filter($request, 'department');
        $position = $this->filter($request, 'position');

        // After switching departments, the old position would match nobody.
        if ($department !== null && $position !== null
            && ! $company->positions()->whereKey((int) $position)->where('department_id', (int) $department)->exists()) {
            $position = null;
        }

        return [
            'search' => $this->filter($request, 'search'),
            'department' => $department,
            'position' => $position,
            'employment' => EmploymentStatus::tryFrom((string) $employment)?->value,
            // People who have left would crowd the list, so start with active.
            'status' => $status === 'any' ? 'any' : (EmployeeStatus::tryFrom((string) $status) ?? EmployeeStatus::Active)->value,
        ];
    }

    /**
     * @param  array{search: string|null, department: string|null, position: string|null, employment: string|null, status: string}  $filters
     * @return HasMany<Employee, Company>
     */
    protected function filteredEmployees(Company $company, array $filters): HasMany
    {
        $query = $company->employees();

        // Match every word, so "Juan Cruz" and "Cruz Juan" both work.
        foreach (array_slice(preg_split('/[\s,]+/u', (string) $filters['search'], flags: PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $this->search($query, $word, ['employee_number', 'first_name', 'middle_name', 'last_name']);
        }

        return $query
            ->when($filters['department'], fn ($query, string $id) => $query->where('department_id', (int) $id))
            ->when($filters['position'], fn ($query, string $id) => $query->where('position_id', (int) $id))
            ->when($filters['employment'], fn ($query, string $value) => $query->where('employment_status', $value))
            ->when($filters['status'] !== 'any', fn ($query) => $query->where('status', $filters['status']));
    }
}
