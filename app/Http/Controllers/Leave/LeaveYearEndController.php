<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Models\LeaveYearClosing;
use App\Models\LeaveYearClosingLine;
use App\Support\Leave\LeaveYearEnd;
use App\Support\PayPeriods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Closing a leave year, and the record of closed ones.
 */
class LeaveYearEndController extends Controller
{
    use ChoosesYear, ListsRecords;

    public function show(Request $request): Response
    {
        $company = $this->company($request);
        $year = $this->year($request, PayPeriods::today()->year - 1);
        $closing = $company->leaveYearClosings()->where('year', $year)
            ->with(['closer:id,name', 'lines.employee', 'lines.leaveType:id,name'])->first();

        return Inertia::render('leave/close-year', [
            'closing' => $closing === null ? null : $this->record($closing),
            'blocker' => $closing === null ? LeaveYearEnd::blocker($company, $year) : null,
            'rows' => $closing === null ? LeaveYearEnd::review($company, $year) : [],
            'leaveTypes' => $company->leaveTypes()->orderBy('name')->get()->map(fn (LeaveType $type) => [
                ...$type->only(['id', 'name', 'carry_expires']),
                'law' => $type->law(),
            ]),
            'year' => (string) $year,
            'years' => $this->yearOptions($company, $year),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2099'],
            'rows' => ['present', 'array', 'max:10000'],
            'rows.*.employee_id' => ['required', 'integer'],
            'rows.*.leave_type_id' => ['required', 'integer'],
            'rows.*.carry' => ['required', 'numeric', 'decimal:0,2', 'between:0,999'],
            'rows.*.cash' => ['required', 'numeric', 'decimal:0,2', 'between:0,999'],
        ], [
            'rows.*.carry.*' => 'Enter the days, or 0.',
            'rows.*.cash.*' => 'Enter the days, or 0.',
        ]);

        LeaveYearEnd::close($this->company($request), (int) $data['year'], array_values(array_map(fn (array $row) => [
            'employee_id' => (int) $row['employee_id'],
            'leave_type_id' => (int) $row['leave_type_id'],
            'carry' => (float) $row['carry'],
            'cash' => (float) $row['cash'],
        ], $data['rows'])), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave for :year is closed.', ['year' => $data['year']])]);

        return to_route('leave.balances.close-year', ['year' => $data['year']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function record(LeaveYearClosing $closing): array
    {
        return [
            'closed_by' => $closing->closer?->name,
            'closed_on' => $closing->created_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
            'lines' => $closing->lines
                ->sortBy(fn (LeaveYearClosingLine $line) => $line->employee->listName().$line->leaveType->name)
                ->map(fn (LeaveYearClosingLine $line) => [
                    'id' => $line->id,
                    'name' => $line->employee->listName(),
                    'type' => $line->leaveType->name,
                    'unused' => (float) $line->unused_days,
                    'carried' => (float) $line->carried_days,
                    'cash' => (float) $line->cash_days,
                    'forfeited' => (float) $line->forfeited_days,
                    'was_edited' => $line->was_edited,
                    'cash_paid' => $line->cash_paid_at !== null,
                ])->values(),
        ];
    }
}
