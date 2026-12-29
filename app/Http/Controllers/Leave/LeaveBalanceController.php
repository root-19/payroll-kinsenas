<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\Employee;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\Leave\BalanceSummary;
use App\Support\Leave\LeaveBalances;
use App\Support\Leave\LeavePolicy;
use App\Support\Leave\LeaveSetup;
use App\Support\PayPeriods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeaveBalanceController extends Controller
{
    use ChoosesYear, ListsEmployees, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $year = $this->year($request);
        $filters = $this->employeeFilters($request, $company);
        $types = LeaveSetup::types($company);
        $query = $this->filteredEmployees($company, $filters)->with('department:id,name');

        if (in_array($request->query('sort'), [null, 'last_name'], true)) {
            $order = $request->query('direction') === 'desc' ? 'desc' : 'asc';
            $query->orderBy('last_name', $order)->orderBy('first_name', $order);
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['last_name'], fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->listName(),
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
            ],
        );

        $ids = array_column($rows->items(), 'id');
        $summaries = LeaveBalances::forYear($company, $year, $ids);

        return Inertia::render('leave/balances', [
            'employees' => $rows,
            'balances' => (object) array_map(
                fn (array $byType) => (object) array_map(fn (BalanceSummary $summary) => $summary->toArray(), $byType),
                $summaries,
            ),
            'leaveTypes' => $types->map(fn (LeaveType $type) => $type->only(['id', 'name', 'code'])),
            'hasEmployees' => $rows->total() > 0 || $company->employees()->exists(),
            'readyCount' => count(array_unique(array_column(
                array_filter(LeaveSetup::proposals($company, $year), fn (array $row) => $row['selected']),
                'employee_id',
            ))),
            'isClosed' => $company->leaveYearClosings()->where('year', $year)->exists(),
            'canCloseLastYear' => $company->leaveBalances()->where('year', PayPeriods::today()->year - 1)->exists()
                && ! $company->leaveYearClosings()->where('year', '>=', PayPeriods::today()->year - 1)->exists(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'years' => $this->yearOptions($company, $year),
            'filters' => [
                'search' => $filters['search'],
                'department' => $filters['department'],
                'year' => (string) $year,
                ...compact('sort', 'direction'),
            ],
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $company = $this->company($request);
        $year = $this->year($request);
        $summaries = LeaveBalances::forYear($company, $year, [$employee->id])[$employee->id] ?? [];
        // Types that were turned off still show while they have days.
        $types = $company->leaveTypes()->orderBy('name')->get()
            ->filter(fn (LeaveType $type) => isset($summaries[$type->id]) || LeaveSetup::types($company)->contains('id', $type->id));

        $adjustments = LeaveAdjustment::query()
            ->join('leave_balances', 'leave_balances.id', '=', 'leave_adjustments.leave_balance_id')
            ->where('leave_balances.employee_id', $employee->id)->where('leave_balances.year', $year)
            ->orderByDesc('leave_adjustments.id')->with('author:id,name')
            ->get(['leave_adjustments.*', 'leave_balances.leave_type_id']);

        return Inertia::render('leave/balance', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->fullName(),
                'employee_number' => $employee->employee_number,
                'employment_status' => $employee->employment_status->label(),
                'date_hired' => $employee->date_hired->toDateString(),
                'regularized_on' => $employee->regularized_on?->toDateString(),
            ],
            'balances' => $types->map(fn (LeaveType $type) => [
                'id' => $type->id,
                'name' => $type->name,
                'basis' => $type->basis()->value,
                'proposal' => LeavePolicy::propose($employee, $type, $year),
                ...($summaries[$type->id] ?? new BalanceSummary($year))->toArray(),
            ])->values(),
            'adjustments' => $adjustments->map(fn (LeaveAdjustment $adjustment) => [
                'id' => $adjustment->id,
                'type' => $types->firstWhere('id', $adjustment->getAttribute('leave_type_id'))?->name,
                'days' => (float) $adjustment->days,
                'reason' => $adjustment->reason,
                'by' => $adjustment->author?->name,
                'on' => $adjustment->created_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
            ]),
            'requests' => $employee->leaveRequests()->during("{$year}-01-01", "{$year}-12-31")
                ->with('leaveType:id,name')->orderByDesc('start_date')->get()
                ->map(fn (LeaveRequest $leave) => [
                    'id' => $leave->id,
                    'type' => $leave->leaveType->name,
                    'start_date' => $leave->start_date,
                    'end_date' => $leave->end_date,
                    'days' => (float) $leave->days,
                    'status_label' => $leave->status->label(),
                ]),
            'year' => (string) $year,
            'years' => $this->yearOptions($company, $year),
            'isClosed' => $company->leaveYearClosings()->where('year', $year)->exists(),
        ]);
    }

    public function adjust(Request $request, Employee $employee): RedirectResponse
    {
        $company = $this->company($request);
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2099'],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('company_id', $company->id)->where('balance_basis', 'yearly')],
            'days' => ['required', 'numeric', 'decimal:0,2', 'between:-366,366', 'not_in:0'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'leave_type_id.*' => 'Choose a leave type.',
            'days.*' => 'Enter the days to add, or a minus number to take days away.',
            'reason.required' => 'Enter a reason.',
        ]);

        LeaveSetup::adjust(
            $employee, $company->leaveTypes()->findOrFail($request->integer('leave_type_id')), (int) $data['year'],
            (float) $data['days'], $data['reason'], $request->user(),
        );

        return $this->backWithToast(__('Balance adjusted.'));
    }
}
