<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Http\Requests\Attendance\ShiftAssignmentRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\ReportPeriods;
use App\Support\Attendance\ShiftPlanner;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ShiftAssignmentController extends Controller
{
    use ListsEmployees, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $today = PayPeriods::today()->toDateString();
        $search = $this->filter($request, 'search');
        $department = $this->filter($request, 'department');
        $shift = $this->filter($request, 'shift');

        $query = $this->filteredEmployees($company, [
            'search' => $search, 'department' => $department, 'position' => null, 'employment' => null, 'status' => 'any',
        ])
            ->whereNotIn('status', $this->left())
            ->when($shift === 'none', fn ($query) => $query->whereNotIn('id', $this->assignedOn($company, $today)))
            ->when($shift !== null && $shift !== 'none', fn ($query) => $query->whereIn(
                'id', $this->assignedOn($company, $today)->where('work_shift_id', (int) $shift),
            ))
            ->with('department:id,name');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['last_name', 'employee_number'], fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->listName(),
                'photo_url' => $employee->photoUrl(),
                'department' => $employee->department?->name,
            ],
        );

        $history = ShiftAssignment::query()
            ->where('company_id', $company->id)
            ->whereIn('employee_id', $rows->pluck('id'))
            ->with('workShift')
            ->orderByDesc('starts_on')
            ->get()
            ->groupBy('employee_id');

        $rows->through(fn (array $row) => [
            ...$row,
            'assignments' => $history->get($row['id'], collect())->map(fn (ShiftAssignment $assignment) => [
                ...$assignment->only(['id', 'starts_on', 'ends_on']),
                'shift' => $assignment->shift()->only(['name', 'starts_at', 'ends_at', 'work_days']),
            ])->values(),
        ]);

        return Inertia::render('attendance/shifts', [
            'employees' => $rows,
            'today' => $today,
            'counts' => [
                'all' => $this->assignable($company)->count(),
                'unassigned' => $this->assignable($company)->whereNotIn('id', $this->assignedOn($company, $today))->count(),
            ],
            'shifts' => $company->workShifts()->orderByDesc('is_active')->orderBy('starts_at')->orderBy('name')
                ->get(['id', 'name', 'starts_at', 'ends_at', 'break_minutes', 'work_days', 'is_active'])
                ->map(fn (WorkShift $shift) => $shift->only(['id', 'name', 'starts_at', 'ends_at', 'work_days', 'is_active'])),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            // People without a shift most likely had one all along, so offer
            // to start with the cut-off that is being recorded.
            'periodStart' => ReportPeriods::current($company)['start'],
            'filters' => compact('search', 'department', 'shift', 'sort', 'direction'),
        ]);
    }

    public function store(ShiftAssignmentRequest $request): RedirectResponse
    {
        $company = $request->company();
        $employees = $this->assignable($company);

        match ($request->validated('target')) {
            'selected' => $employees->whereKey($request->validated('employee_ids')),
            'department' => $employees->where('department_id', $request->integer('department_id')),
            'unassigned' => $employees->whereNotIn('id', $this->assignedOn($company, PayPeriods::today()->toDateString())),
            default => $employees,
        };

        $ids = array_values(array_map(intval(...), $employees->pluck('id')->all()));
        $shift = $company->workShifts()->whereKey($request->integer('work_shift_id'))->firstOrFail();

        if ($ids === []) {
            return $this->backWithToast(__('Nobody to assign: no employees match that choice.'), 'info');
        }

        $start = $request->validated('starts_on');
        $end = $request->validated('ends_on');

        DB::transaction(function () use ($company, $ids, $shift, $start, $end): void {
            ShiftPlanner::assign($company, $ids, $shift, $start, $end);

            $only = count($ids) === 1 ? $company->employees()->find($ids[0]) : null;
            $day = fn (string $date) => CarbonImmutable::parse($date)->format('j M Y');
            Audit::record(
                AuditModule::Attendance, AuditAction::Changed,
                "Assigned {$shift->name} to ".($only?->fullName() ?? Audit::count(count($ids), 'employee'))
                    .($end === null ? " from {$day($start)}." : " for {$day($start)} to {$day($end)}."),
                $only,
            );
        });

        return $this->backWithToast("{$shift->name} assigned to ".(count($ids) === 1 ? '1 employee.' : count($ids).' employees.'));
    }

    /**
     * @return HasMany<Employee, Company>
     */
    private function assignable(Company $company): HasMany
    {
        return $company->employees()->whereNotIn('status', $this->left());
    }

    /**
     * @return Builder<ShiftAssignment>
     */
    private function assignedOn(Company $company, string $date): Builder
    {
        return ShiftAssignment::query()->where('company_id', $company->id)->during($date)->select('employee_id');
    }

    /**
     * @return list<EmployeeStatus>
     */
    private function left(): array
    {
        return [EmployeeStatus::Resigned, EmployeeStatus::Terminated];
    }
}
