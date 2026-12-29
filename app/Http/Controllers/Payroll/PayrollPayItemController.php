<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\PayItemKind;
use App\Enums\TaxTreatment;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayItemRequest;
use App\Models\PayrollPayItem;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Allowances and bonuses. Approved payrolls keep their own copy, so changes
 * here only reach drafts and later payrolls.
 */
class PayrollPayItemController extends Controller
{
    use ListsEmployeeOptions, ListsRecords, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $repeats = $this->filter($request, 'repeats');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'kind' => PayItemKind::tryFrom((string) $this->filter($request, 'kind'))?->value,
            'repeats' => in_array($repeats, ['every', 'once'], true) ? $repeats : null,
        ];
        $query = $company->hasMany(PayrollPayItem::class)
            ->when($filters['search'], fn ($query, $term) => $query->whereIn('employee_id', $this->employeesNamed($company, $term)))
            ->when($filters['kind'], fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['repeats'], fn ($query, $repeats) => $query->where('is_recurring', $repeats === 'every'))
            ->with('employee');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['starts_on', 'label', 'amount'],
            fn (PayrollPayItem $item) => [
                ...$item->only(['id', 'employee_id', 'label', 'amount', 'is_recurring', 'starts_on', 'ends_on']),
                'employee' => $item->employee->listName(),
                'kind' => $item->kind->value,
                'kind_label' => $item->kind->label(),
                'tax_treatment' => $item->tax_treatment->value,
            ],
        );

        return Inertia::render('payroll/pay-items', [
            'items' => $rows,
            'employees' => $this->employeeOptions($company),
            'kinds' => PayItemKind::options(),
            'taxTreatments' => TaxTreatment::options(),
            'today' => PayPeriods::today()->toDateString(),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function store(PayItemRequest $request): RedirectResponse
    {
        $item = $request->company()->hasMany(PayrollPayItem::class)->make($request->validated());
        $this->change($item, AuditAction::Added, 'Added', fn () => $item->save());

        return $this->backWithToast('Saved.');
    }

    public function update(PayItemRequest $request, PayrollPayItem $payrollPayItem): RedirectResponse
    {
        $this->change($payrollPayItem, AuditAction::Changed, 'Changed', fn () => $payrollPayItem->update($request->validated()));

        return $this->backWithToast('Saved. Update the figures of open drafts to use it.');
    }

    public function destroy(PayrollPayItem $payrollPayItem): RedirectResponse
    {
        $this->change($payrollPayItem, AuditAction::Deleted, 'Deleted', fn () => $payrollPayItem->delete());

        return $this->backWithToast('Deleted.');
    }

    /**
     * @param  Closure(): mixed  $change
     */
    private function change(PayrollPayItem $item, AuditAction $action, string $verb, Closure $change): void
    {
        DB::transaction(function () use ($item, $action, $verb, $change): void {
            $change();
            $kind = mb_strtolower($item->kind->label());
            Audit::record(AuditModule::Payroll, $action, "{$verb} {$kind} \"{$item->label}\" of {$item->employee()->first()?->fullName()}.", $item);
        });
    }
}
