<?php

namespace App\Http\Controllers\Leave;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Support\Leave\LeaveSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The review that gives everyone their days for a year.
 */
class LeaveSetupController extends Controller
{
    use ChoosesYear, ListsRecords;

    public function show(Request $request): Response
    {
        $company = $this->company($request);
        $year = $this->year($request);

        return Inertia::render('leave/set-up', [
            'rows' => LeaveSetup::proposals($company, $year),
            'leaveTypes' => LeaveSetup::types($company)->map(fn (LeaveType $type) => [
                ...$type->only(['id', 'name']),
                'days' => (float) $type->days_per_year,
                'law' => $type->law(),
            ]),
            'hasEmployees' => $company->employees()->exists(),
            'isClosed' => $company->leaveYearClosings()->where('year', $year)->exists(),
            'year' => (string) $year,
            'years' => $this->yearOptions($company, $year),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2099'],
            'rows' => ['required', 'array', 'max:10000'],
            'rows.*.employee_id' => ['required', 'integer'],
            'rows.*.leave_type_id' => ['required', 'integer'],
            'rows.*.days' => ['required', 'numeric', 'decimal:0,2', 'between:0,366'],
        ], [
            'rows.required' => 'Select at least one row to save.',
            'rows.*.days.*' => 'Enter 0 to 366 days.',
        ]);

        $added = LeaveSetup::save($this->company($request), (int) $data['year'], array_values(array_map(fn (array $row) => [
            'employee_id' => (int) $row['employee_id'],
            'leave_type_id' => (int) $row['leave_type_id'],
            'days' => (float) $row['days'],
        ], $data['rows'])));

        Inertia::flash('toast', $added === 0
            ? ['type' => 'info', 'message' => __('Those balances were already set up.')]
            : ['type' => 'success', 'message' => $added.($added === 1 ? ' balance saved.' : ' balances saved.')]);

        return to_route('leave.balances.index', ['year' => $data['year']]);
    }
}
