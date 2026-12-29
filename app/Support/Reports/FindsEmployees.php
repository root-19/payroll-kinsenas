<?php

namespace App\Support\Reports;

use App\Enums\EmployeeStatus;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The employees a report covers, with the search and filters of the employee list.
 */
trait FindsEmployees
{
    use ListsEmployees;

    /**
     * @return HasMany<Employee, Company>
     */
    private function employees(ReportQuery $query, bool $anyStatus = false): HasMany
    {
        $status = $anyStatus ? 'any' : $query->status;

        return $this->filteredEmployees($query->company, [
            'search' => $query->search,
            'department' => $query->department === null ? null : (string) $query->department,
            'position' => null,
            'employment' => null,
            'status' => $status === 'current' ? 'any' : $status,
        ])
            ->when($status === 'current', fn ($employees) => $employees->whereNotIn('status', self::left()))
            ->with(['department:id,name', 'position:id,title'])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');
    }

    /**
     * @return list<EmployeeStatus>
     */
    private static function left(): array
    {
        return array_values(array_filter(EmployeeStatus::cases(), fn (EmployeeStatus $status) => $status->hasLeft()));
    }
}
