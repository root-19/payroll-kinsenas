<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\LoanType;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\LoanRequest;
use App\Models\PayrollLoan;
use App\Models\PayrollLoanEntry;
use App\Support\PayPeriods;
use App\Support\Payroll\LoanLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollLoanController extends Controller
{
    use ListsEmployeeOptions, ListsRecords, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $state = $this->filter($request, 'state');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'type' => LoanType::tryFrom((string) $this->filter($request, 'type'))?->value,
            'state' => in_array($state, ['active', 'paused', 'paid'], true) ? $state : null,
        ];
        $query = $company->hasMany(PayrollLoan::class)
            ->when($filters['search'], fn ($query, $term) => $query->whereIn('employee_id', $this->employeesNamed($company, $term)))
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['state'] === 'paid', fn ($query) => $query->where('balance', '<=', 0))
            ->when($filters['state'] === 'paused', fn ($query) => $query->where('balance', '>', 0)->where('is_paused', true))
            ->when($filters['state'] === 'active', fn ($query) => $query->where('balance', '>', 0)->where('is_paused', false))
            ->with('employee');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['starts_on', 'amount', 'balance'], $this->row(...),
        );

        return Inertia::render('payroll/loans', [
            'loans' => $rows,
            'employees' => $this->employeeOptions($company),
            'types' => LoanType::options(),
            'today' => PayPeriods::today()->toDateString(),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function show(PayrollLoan $payrollLoan): Response
    {
        return Inertia::render('payroll/loan', [
            'loan' => $this->row($payrollLoan),
            'entries' => $payrollLoan->entries()->orderByDesc('id')->paginate(self::PER_PAGE)
                ->through(fn (PayrollLoanEntry $entry) => $entry->only(['id', 'kind', 'entry_date', 'amount', 'balance_after', 'note', 'payroll_run_id'])),
            'today' => PayPeriods::today()->toDateString(),
        ]);
    }

    public function store(LoanRequest $request): RedirectResponse
    {
        LoanLedger::open($request->company()->id, $request->validated());

        return $this->backWithToast('Saved. It is deducted from the first payday on or after the start date.');
    }

    public function update(LoanRequest $request, PayrollLoan $payrollLoan): RedirectResponse
    {
        LoanLedger::change($payrollLoan, $request->validated());

        return $this->backWithToast('Loan updated.');
    }

    public function payment(Request $request, PayrollLoan $payrollLoan): RedirectResponse
    {
        /** @var array{amount: numeric-string, entry_date: string, note?: string|null} $values */
        $values = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.PayPeriods::today()->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ], attributes: ['entry_date' => 'date']);

        LoanLedger::pay($payrollLoan, (string) $values['amount'], $values['entry_date'], $values['note'] ?? null);

        return $this->backWithToast('Payment recorded.');
    }

    public function destroy(PayrollLoan $payrollLoan): RedirectResponse
    {
        if ($payrollLoan->entries()->exists()) {
            return $this->backWithToast('This loan has payments on record, so it cannot be deleted. Pause it instead.', 'error');
        }

        LoanLedger::delete($payrollLoan);

        return $this->backWithToast('Loan deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PayrollLoan $loan): array
    {
        return [
            ...$loan->only(['id', 'employee_id', 'label', 'amount', 'amortization', 'balance', 'starts_on', 'is_paused']),
            'name' => $loan->name(),
            'employee' => $loan->employee->listName(),
            'type' => $loan->type->value,
            'type_label' => $loan->type->label(),
            'state' => $loan->state(),
        ];
    }
}
