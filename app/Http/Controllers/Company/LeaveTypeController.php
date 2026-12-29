<?php

namespace App\Http\Controllers\Company;

use App\Enums\FirstYearLeave;
use App\Enums\LeaveEligibility;
use App\Enums\UnusedLeave;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\LeaveTypeRequest;
use App\Models\Company;
use App\Models\LeaveType;
use App\Support\CommonLeaveTypes;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');
        $paid = $this->filter($request, 'paid');

        $query = $company->leaveTypes();
        $this->search($query, $search, ['name', 'code']);
        $this->filterStatus($query, $status);

        if ($paid === 'paid' || $paid === 'unpaid') {
            $query->where('is_paid', $paid === 'paid');
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['name', 'code', 'days_per_year'],
            fn (LeaveType $leaveType) => [
                ...$leaveType->only([
                    'id', 'name', 'code', 'days_per_year', 'counts_calendar_days', 'eligibility_months',
                    'carry_max_days', 'carry_expires', 'is_paid', 'notes', 'is_active',
                ]),
                'balance_basis' => $leaveType->basis()->value,
                'eligibility' => ($leaveType->eligibility ?? LeaveEligibility::Regular)->value,
                'first_year' => ($leaveType->first_year ?? FirstYearLeave::Full)->value,
                'unused_policy' => ($leaveType->unused_policy ?? UnusedLeave::Forfeit)->value,
                'law' => $leaveType->law(),
            ],
        );

        return Inertia::render('company/leave-types', [
            'leaveTypes' => $rows,
            'presets' => $this->missingPresets(CommonLeaveTypes::presets(), $company->leaveTypes(), $this->identity()),
            'lawNames' => CommonLeaveTypes::lawNames(),
            'filters' => compact('search', 'status', 'paid', 'sort', 'direction'),
        ]);
    }

    public function store(LeaveTypeRequest $request): RedirectResponse
    {
        $request->company()->leaveTypes()->create($request->validated());

        return $this->backWithToast(__('Leave type added.'));
    }

    public function update(LeaveTypeRequest $request, LeaveType $leaveType): RedirectResponse
    {
        $leaveType->update($request->validated());

        return $this->backWithToast(__('Leave type saved.'));
    }

    public function destroy(LeaveType $leaveType): RedirectResponse
    {
        // The tables are missing until the latest migration has been run.
        if (Schema::hasTable('leave_requests') && ($leaveType->requests()->exists() || $leaveType->balances()->exists())) {
            return $this->backWithToast(__(':name has balances or requests, so it stays. Turn it off instead.', ['name' => $leaveType->name]), 'error');
        }

        $leaveType->delete();

        return $this->backWithToast(__('Leave type deleted.'));
    }

    /**
     * Save the reviewed common leave types.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $added = $this->savePresets(
            $request,
            CommonLeaveTypes::presets(),
            fn (Company $company) => $company->leaveTypes(),
            LeaveTypeRequest::class,
            $this->identity(),
        );

        return $this->backWithPresetToast($added, 'leave type', 'leave types');
    }

    /**
     * Either the name or the code is enough: SL stands for sick leave in most
     * companies, whatever its full name.
     *
     * @return Closure(array<string, mixed>): list<string>
     */
    private function identity(): Closure
    {
        return fn (array $values) => ["name:{$values['name']}", "code:{$values['code']}"];
    }
}
