<?php

namespace App\Support\Leave;

use App\Enums\LeaveStatus;
use App\Models\Company;
use App\Models\LeaveRequest;

/**
 * Approved leave by employee and day, for attendance and payroll.
 */
final class LeaveDays
{
    /**
     * Get the leave on each day of a period. Days that do not count as leave,
     * such as rest days within a vacation, are left out. Two half days of
     * different leave on one date give two entries.
     *
     * @param  iterable<int>  $employeeIds
     * @param  string  $from  Y-m-d
     * @param  string  $to  Y-m-d
     * @return array<int, array<string, non-empty-list<array{request_id: int, leave_type_id: int, name: string, is_paid: bool, half_day: string|null}>>> By employee ID and date
     */
    public static function forDates(Company $company, iterable $employeeIds, string $from, string $to): array
    {
        $requests = LeaveRequest::query()
            ->where('company_id', $company->id)
            ->whereIn('employee_id', $employeeIds)
            ->where('status', LeaveStatus::Approved)
            ->during($from, $to)
            ->with(['leaveType:id,name', 'requestDays' => fn ($query) => $query->whereBetween('date', [$from, $to])])
            ->orderBy('start_date')
            // Morning before afternoon.
            ->orderByDesc('half_day')
            ->get();

        $days = [];

        foreach ($requests as $request) {
            foreach ($request->requestDays as $day) {
                $days[$request->employee_id][$day->date][] = [
                    'request_id' => $request->id,
                    'leave_type_id' => $request->leave_type_id,
                    'name' => $request->leaveType->name,
                    'is_paid' => $request->is_paid,
                    'half_day' => $request->half_day?->value,
                ];
            }
        }

        return $days;
    }
}
