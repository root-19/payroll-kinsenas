<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\ContributionTiming;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollProfile;
use App\Models\PayrollSetting;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * When contributions are taken, and the pay rules of each employee.
 */
class PayrollSettingController extends Controller
{
    use ListsEmployeeOptions, ListsRecords, ShowsToasts;

    public function edit(Request $request): Response
    {
        $company = $this->company($request);
        $filters = ['search' => $this->filter($request, 'search')];
        $profiles = PayrollProfile::query()->where('company_id', $company->id)->get()->keyBy('employee_id');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $company->employees()->with('position:id,title')
                ->when($filters['search'], fn ($query, $term) => $query->whereIn('id', $this->employeesNamed($company, $term))),
            ['last_name'],
            fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->listName(),
                'employee_number' => $employee->employee_number,
                'position' => $employee->position?->title,
                'is_minimum_wage_earner' => $profiles->get($employee->id)->is_minimum_wage_earner ?? false,
                'earns_premiums' => $profiles->get($employee->id)->earns_premiums ?? true,
            ],
        );

        return Inertia::render('payroll/settings', [
            'timing' => PayrollSetting::timingFor($company)->value,
            'isSaved' => PayrollSetting::query()->where('company_id', $company->id)->exists(),
            'timings' => ContributionTiming::options(),
            'employees' => $rows,
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $this->company($request);
        $values = $request->validate(['contribution_timing' => ['required', Rule::enum(ContributionTiming::class)]]);

        DB::transaction(function () use ($company, $values): void {
            $old = PayrollSetting::timingFor($company);
            $setting = PayrollSetting::query()->where('company_id', $company->id)->first() ?? new PayrollSetting;
            $setting->forceFill(['company_id' => $company->id, ...$values])->save();
            Audit::record(AuditModule::Payroll, AuditAction::Changed, 'Changed the payroll settings.', $setting, [
                ['label' => 'Contributions', 'old' => $old->label(), 'new' => $setting->contribution_timing->label()],
            ]);
        });

        return $this->backWithToast('Payroll settings saved. They apply to drafts once their figures are updated.');
    }

    public function employee(Request $request, Employee $employee): RedirectResponse
    {
        $values = $request->validate([
            'is_minimum_wage_earner' => ['required', 'boolean'],
            'earns_premiums' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($employee, $values): void {
            $profile = PayrollProfile::query()->where('company_id', $employee->company_id)
                ->where('employee_id', $employee->id)->first() ?? new PayrollProfile;
            $profile->forceFill(['company_id' => $employee->company_id, 'employee_id' => $employee->id, ...$values])->save();
            Audit::record(AuditModule::Payroll, AuditAction::Changed, "Changed the pay rules of {$employee->fullName()}.", $profile);
        });

        return $this->backWithToast("Pay rules of {$employee->fullName()} saved.");
    }
}
