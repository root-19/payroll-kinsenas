<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds employees for the payroll lists and forms.
 */
trait ListsEmployeeOptions
{
    /**
     * @return list<array{value: string, label: string}>
     */
    protected function employeeOptions(Company $company): array
    {
        return array_values($company->employees()
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'company_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_number'])
            ->map(fn (Employee $employee) => ['value' => (string) $employee->id, 'label' => "{$employee->listName()} ({$employee->employee_number})"])
            ->all());
    }

    /**
     * Find employees by name or ID. Each word may match another part of the
     * name.
     *
     * @return Builder<Employee>
     */
    protected function employeesNamed(Company $company, string $term): Builder
    {
        $query = Employee::withTrashed()->where('company_id', $company->id)->select('id');

        foreach (preg_split('/[\s,]+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $query->where(fn (Builder $query) => $query
                ->whereRaw("first_name like ? escape '!'", [$pattern])
                ->orWhereRaw("middle_name like ? escape '!'", [$pattern])
                ->orWhereRaw("last_name like ? escape '!'", [$pattern])
                ->orWhereRaw("employee_number like ? escape '!'", [$pattern]));
        }

        return $query;
    }
}
