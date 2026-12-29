<?php

namespace App\Support\Reports;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequestDay;
use App\Support\Leave\LeaveBalances;
use Illuminate\Support\Collection;

final class LeaveReport implements Report
{
    use FindsEmployees;

    public function title(): string
    {
        return 'Leave';
    }

    public function views(): array
    {
        return [
            new ReportView('balances', 'Balances', 'year', ['search', 'department', 'status', 'leave_type']),
            new ReportView('usage', 'Days taken', 'range', ['search', 'department', 'status', 'leave_type']),
            new ReportView('types', 'By leave type', 'range', ['department', 'status']),
        ];
    }

    public function table(ReportQuery $query): ReportTable
    {
        return match ($query->view) {
            'usage' => $this->usage($query),
            'types' => $this->types($query),
            default => $this->balances($query),
        };
    }

    private function balances(ReportQuery $query): ReportTable
    {
        $year = (int) substr($query->start, 0, 4);
        $types = $query->company->leaveTypes()->orderBy('name')->get();
        $summaries = LeaveBalances::forYear($query->company, $year);
        $rows = [];

        foreach ($this->employees($query)->get() as $employee) {
            foreach ($types as $type) {
                $summary = $summaries[$employee->id][$type->id] ?? null;

                if ($summary === null || ($query->leaveType !== null && $query->leaveType !== $type->id)) {
                    continue;
                }

                $isSetUp = $summary->isSetUp();
                $rows[] = [
                    'id' => count($rows) + 1,
                    'name' => $employee->listName(),
                    'employee_number' => $employee->employee_number,
                    'department' => $employee->department?->name,
                    'type' => $type->name,
                    'entitlement' => $summary->entitlement,
                    'carried' => $isSetUp ? $summary->carried : null,
                    'adjusted' => $isSetUp ? $summary->adjusted : null,
                    'used' => $summary->used,
                    'pending' => $summary->pending,
                    'expired' => $isSetUp ? $summary->expired() : null,
                    'available' => $isSetUp ? $summary->available() : null,
                ];
            }
        }

        return new ReportTable([
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID'),
            new ReportColumn('department', 'Department', width: 1.3),
            new ReportColumn('type', 'Leave type', width: 1.5),
            new ReportColumn('entitlement', 'Given', 'days', total: true, width: 0.7),
            new ReportColumn('carried', 'Carried over', 'days', total: true, width: 0.7),
            new ReportColumn('adjusted', 'Adjusted', 'days', total: true, width: 0.7),
            new ReportColumn('used', 'Used', 'days', total: true, width: 0.7),
            new ReportColumn('pending', 'Pending', 'days', total: true, width: 0.7),
            new ReportColumn('expired', 'Expired', 'days', total: true, width: 0.7),
            new ReportColumn('available', 'Available', 'days', total: true, width: 0.8),
        ], $rows, 'In days. Given and Available are empty for leave without a yearly balance, or when the balance is not set up yet.', $summaries !== []);
    }

    private function usage(ReportQuery $query): ReportTable
    {
        $employees = $this->employees($query)->get()->keyBy('id');
        $rows = [];

        foreach ($this->days($query, $employees->keys()) as $day) {
            $employee = $employees[$day->employee_id];
            $key = "{$employee->listName()}|{$day->employee_id}|{$day->type}|{$day->is_paid}";
            $rows[$key] ??= [
                'name' => $employee->listName(),
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
                'type' => $day->type,
                'pay' => $day->is_paid ? 'Paid' : 'Unpaid',
                'approved' => 0.0,
                'pending' => 0.0,
            ];
            $rows[$key][$day->status === LeaveStatus::Approved->value ? 'approved' : 'pending'] += (float) $day->days;
        }

        ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);
        $rows = array_values($rows);

        return new ReportTable([
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID'),
            new ReportColumn('department', 'Department', width: 1.4),
            new ReportColumn('type', 'Leave type', width: 1.5),
            new ReportColumn('pay', 'Paid or unpaid'),
            new ReportColumn('approved', 'Approved days', 'days', total: true),
            new ReportColumn('pending', 'Pending days', 'days', total: true),
        ], array_map(fn (array $row, int $index) => ['id' => $index + 1, ...$row], $rows, array_keys($rows)), $this->daysNote(), $query->company->leaveRequests()->exists());
    }

    private function types(ReportQuery $query): ReportTable
    {
        $rows = [];

        foreach ($this->days($query, $this->employees($query)->pluck('id')) as $day) {
            $rows[$day->type] ??= ['approved' => 0.0, 'pending' => 0.0, 'requests' => [], 'employees' => []];
            $rows[$day->type][$day->status === LeaveStatus::Approved->value ? 'approved' : 'pending'] += (float) $day->days;
            $rows[$day->type]['requests'][$day->request_id] = true;
            $rows[$day->type]['employees'][$day->employee_id] = true;
        }

        ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);

        return new ReportTable([
            new ReportColumn('type', 'Leave type', width: 2),
            // Without a total: one person can take several kinds of leave.
            new ReportColumn('employees', 'Employees', 'count'),
            new ReportColumn('requests', 'Requests', 'count', total: true),
            new ReportColumn('approved', 'Approved days', 'days', total: true),
            new ReportColumn('pending', 'Pending days', 'days', total: true),
        ], array_map(fn (string $type, int $index) => [
            'id' => $index + 1,
            'type' => $type,
            'employees' => count($rows[$type]['employees']),
            'requests' => count($rows[$type]['requests']),
            'approved' => $rows[$type]['approved'],
            'pending' => $rows[$type]['pending'],
        ], array_keys($rows), array_keys(array_keys($rows))), $this->daysNote(), $query->company->leaveRequests()->exists());
    }

    private function daysNote(): string
    {
        return 'Counts only the days that fall inside the period. Declined and cancelled requests are left out.';
    }

    /**
     * Get the days of pending and approved leave inside the period.
     *
     * @param  Collection<int, int>  $employeeIds
     * @return Collection<int, object{request_id: int, employee_id: int, type: string, is_paid: int|bool, status: string, days: string}>
     */
    private function days(ReportQuery $query, Collection $employeeIds): Collection
    {
        /** @var Collection<int, object{request_id: int, employee_id: int, type: string, is_paid: int|bool, status: string, days: string}> */
        return LeaveRequestDay::query()->toBase()
            ->join('leave_requests', 'leave_requests.id', '=', 'leave_request_days.leave_request_id')
            ->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->where('leave_requests.company_id', $query->company->id)
            ->whereIn('leave_requests.employee_id', $employeeIds)
            ->whereIn('leave_requests.status', LeaveStatus::HOLDING)
            ->whereBetween('leave_request_days.date', [$query->start, $query->end])
            ->when($query->leaveType, fn ($days, int $id) => $days->where('leave_requests.leave_type_id', $id))
            ->groupBy('leave_requests.id', 'leave_requests.employee_id', 'leave_types.name', 'leave_requests.is_paid', 'leave_requests.status')
            ->selectRaw('leave_requests.id as request_id, leave_requests.employee_id, leave_types.name as type, leave_requests.is_paid, leave_requests.status, sum(leave_request_days.days) as days')
            ->get();
    }
}
