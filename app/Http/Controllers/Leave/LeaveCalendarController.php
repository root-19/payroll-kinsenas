<?php

namespace App\Http\Controllers\Leave;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who is away, by month. It never carries reasons or attachments.
 */
class LeaveCalendarController extends Controller
{
    use ListsRecords;

    public function __invoke(Request $request): Response
    {
        $company = $this->company($request);
        $month = $this->filter($request, 'month');
        $department = $this->filter($request, 'department');
        $type = $this->filter($request, 'type');

        $start = $month !== null && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1
            ? CarbonImmutable::parse("{$month}-01")
            : PayPeriods::today()->startOfMonth();
        $period = [$start->toDateString(), $start->endOfMonth()->toDateString()];

        $leave = $company->leaveRequests()->holding()->during(...$period)
            ->whereIn('employee_id', $company->employees()
                ->when($department, fn ($query, string $id) => $query->where('department_id', (int) $id))->select('id'))
            ->when($type, fn ($query, string $id) => $query->where('leave_type_id', (int) $id))
            ->with(['employee', 'leaveType:id,name,code', 'requestDays' => fn ($query) => $query->whereBetween('date', $period)])
            ->get()
            ->sortBy(fn (LeaveRequest $leave) => $leave->employee->listName());

        $days = [];

        foreach ($leave as $item) {
            foreach ($item->requestDays as $day) {
                $days[$day->date][] = [
                    'id' => $item->id,
                    'name' => $item->employee->listName(),
                    'type' => $item->leaveType->name,
                    'code' => $item->leaveType->code,
                    'half_day' => $item->half_day?->label(),
                    'is_pending' => $item->status === LeaveStatus::Pending,
                ];
            }
        }

        return Inertia::render('leave/calendar', [
            'month' => $start->format('Y-m'),
            'today' => PayPeriods::today()->toDateString(),
            'days' => (object) $days,
            'holidays' => $company->holidays()->whereBetween('date', $period)->orderBy('date')->get()
                ->map(fn (Holiday $holiday) => ['date' => $holiday->date, 'name' => $holiday->name, 'type' => $holiday->type->label()]),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'leaveTypes' => $company->leaveTypes()->orderBy('name')->get(['id', 'name']),
            'filters' => compact('department', 'type'),
        ]);
    }
}
