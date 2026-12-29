<?php

namespace App\Support\Reports;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Models\Employee;

final class EmployeeReport implements Report
{
    use FindsEmployees;

    public function title(): string
    {
        return 'Employees';
    }

    public function views(): array
    {
        return [
            new ReportView('list', 'Master list', 'none', ['search', 'department', 'status']),
            new ReportView('headcount', 'Headcount', 'none', ['department']),
            new ReportView('movement', 'Hires and exits', 'range', ['search', 'department']),
        ];
    }

    public function table(ReportQuery $query): ReportTable
    {
        return match ($query->view) {
            'headcount' => $this->headcount($query),
            'movement' => $this->movement($query),
            default => $this->list($query),
        };
    }

    private function list(ReportQuery $query): ReportTable
    {
        $rows = array_map(fn (Employee $employee) => [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name' => $employee->listName(),
            'department' => $employee->department?->name,
            'position' => $employee->position?->title,
            'employment' => $employee->employment_status->label(),
            'date_hired' => $employee->date_hired->toDateString(),
            'status' => $employee->status->label(),
            'end_date' => $employee->end_date?->toDateString(),
        ], array_values($this->employees($query)->get()->all()));

        return new ReportTable([
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID'),
            new ReportColumn('department', 'Department', width: 1.4),
            new ReportColumn('position', 'Position', width: 1.6),
            new ReportColumn('employment', 'Employment'),
            new ReportColumn('date_hired', 'Date hired', 'date'),
            new ReportColumn('status', 'Status', width: 0.8),
            new ReportColumn('end_date', 'Last day', 'date'),
        ], $rows, hasRecords: $rows !== [] || $query->company->employees()->exists());
    }

    /**
     * Count the people who work here today. Those who left are not included.
     */
    private function headcount(ReportQuery $query): ReportTable
    {
        $counts = [];
        $names = $query->company->departments()->pluck('name', 'id');

        $groups = $query->company->employees()
            ->whereNotIn('status', self::left())
            ->when($query->department, fn ($employees, int $id) => $employees->where('department_id', $id))
            ->toBase()
            ->groupBy('department_id', 'employment_status', 'status')
            ->selectRaw('department_id, employment_status, status, count(*) as people')
            ->get();

        foreach ($groups as $group) {
            $id = (int) $group->department_id;

            foreach (["type_{$group->employment_status}", "status_{$group->status}", 'total'] as $key) {
                $counts[$id][$key] = ($counts[$id][$key] ?? 0) + (int) $group->people;
            }
        }

        $columns = [new ReportColumn('department', 'Department', width: 1.8)];

        foreach (EmploymentStatus::cases() as $type) {
            $columns[] = new ReportColumn("type_{$type->value}", $type->label(), 'count', total: true);
        }

        $columns[] = new ReportColumn('total', 'Total', 'count', total: true);
        $columns[] = new ReportColumn('status_'.EmployeeStatus::OnLeave->value, 'Of these, on leave', 'count', total: true);
        $columns[] = new ReportColumn('status_'.EmployeeStatus::Suspended->value, 'Of these, suspended', 'count', total: true);

        $rows = [];

        foreach ($counts as $id => $row) {
            $rows[] = [
                'id' => $id,
                'department' => $names[$id] ?? 'No department',
                ...array_fill_keys(array_map(fn (ReportColumn $column) => $column->key, array_slice($columns, 1)), 0),
                ...array_diff_key($row, ['status_active' => 0]),
            ];
        }

        // People without a department come last.
        usort($rows, fn (array $a, array $b) => [$a['id'] === 0, $a['department']] <=> [$b['id'] === 0, $b['department']]);

        return new ReportTable($columns, $rows, 'Counts people who work here today. Resigned and terminated employees are left out.', $rows !== [] || $query->company->employees()->exists());
    }

    private function movement(ReportQuery $query): ReportTable
    {
        $period = [$query->start, $query->end];
        $rows = [];

        $employees = $this->employees($query, anyStatus: true)
            ->where(fn ($employees) => $employees
                ->whereBetween('date_hired', $period)
                ->orWhere(fn ($employees) => $employees->whereIn('status', self::left())->whereBetween('end_date', $period)))
            ->get();

        foreach ($employees as $employee) {
            $hired = $employee->date_hired->toDateString();
            $left = $employee->status->hasLeft() ? $employee->end_date?->toDateString() : null;
            $person = [
                'name' => $employee->listName(),
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'employment' => $employee->employment_status->label(),
            ];

            if ($hired >= $query->start && $hired <= $query->end) {
                $rows[] = ['id' => $employee->id * 2, ...$person, 'date' => $hired, 'movement' => 'Hired'];
            }

            if ($left !== null && $left >= $query->start && $left <= $query->end) {
                $rows[] = ['id' => $employee->id * 2 + 1, ...$person, 'date' => $left, 'movement' => $employee->status->label()];
            }
        }

        usort($rows, fn (array $a, array $b) => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        $hires = count(array_filter($rows, fn (array $row) => $row['movement'] === 'Hired'));

        return new ReportTable([
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('date', 'Date', 'date'),
            new ReportColumn('movement', 'Movement'),
            new ReportColumn('employee_number', 'Employee ID'),
            new ReportColumn('department', 'Department', width: 1.4),
            new ReportColumn('position', 'Position', width: 1.6),
            new ReportColumn('employment', 'Employment'),
        ], $rows, 'Hired: '.$hires.'. Left: '.(count($rows) - $hires).'.', $query->company->employees()->exists());
    }
}
