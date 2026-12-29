<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\AdjustmentKind;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\TaxTreatment;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\PayrollRunRequest;
use App\Models\Company;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollLoan;
use App\Models\PayrollRun;
use App\Models\PayrollRunEvent;
use App\Support\PayPeriods;
use App\Support\Payroll\PayCalendar;
use App\Support\Payroll\PayrollRuns;
use App\Support\Payroll\Payslips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payrolls from draft to paid. PayrollRuns checks and saves every step.
 */
class PayrollRunController extends Controller
{
    use ListsRecords, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $year = $this->filter($request, 'year');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'type' => PayrollRunType::tryFrom((string) $this->filter($request, 'type'))?->value,
            'status' => PayrollStatus::tryFrom((string) $this->filter($request, 'status'))?->value,
            'year' => preg_match('/^20\d\d$/', (string) $year) === 1 ? $year : null,
        ];

        // Newest first until another order is chosen.
        if ($this->filter($request, 'sort') === null) {
            $request->query->set('direction', 'desc');
        }

        $query = $company->hasMany(PayrollRun::class)
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
            ->when($filters['year'], fn ($query, $year) => $query->whereBetween('payday', ["{$year}-01-01", "{$year}-12-31"]))
            ->when($filters['search'], fn ($query) => $query->whereIn('id', $this->search(
                $company->hasMany(PayrollItem::class), $filters['search'], ['employee_name', 'list_name', 'employee_number'],
            )->select('payroll_run_id')));

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['payday', 'period_start', 'net', 'gross'], $this->summary(...),
        );

        return Inertia::render('payroll/index', [
            'runs' => $rows,
            'types' => PayrollRunType::options(),
            'statuses' => PayrollStatus::options(),
            'years' => $company->hasMany(PayrollRun::class)->pluck('payday')
                ->map(fn (mixed $payday) => substr((string) $payday, 0, 4))->unique()->sortDesc()->values(),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function create(Request $request): Response
    {
        $company = $this->company($request);
        $today = PayPeriods::today();
        $runs = $company->hasMany(PayrollRun::class)->get(['id', 'type', 'period_start', 'period_end']);
        $regular = $runs->where('type', PayrollRunType::Regular);

        return Inertia::render('payroll/create', [
            'hasSchedule' => $company->payrollSchedule !== null,
            'periods' => array_map(fn (array $period) => [
                'start' => $period['start'], 'end' => $period['end'], 'payday' => $period['payday'],
                'run_id' => $regular->first(fn (PayrollRun $run) => $run->period_start <= $period['end'] && $run->period_end >= $period['start'])?->id,
            ], PayCalendar::recent($company)),
            // Employers must pay it by December 24.
            'thirteenthPayday' => max("{$today->year}-12-24", $today->toDateString()),
            'thirteenthYears' => $runs->where('type', PayrollRunType::ThirteenthMonth)->map(fn (PayrollRun $run) => $run->year())->values(),
            'headcount' => $company->employees()->count(),
        ]);
    }

    public function store(PayrollRunRequest $request): RedirectResponse
    {
        $run = PayrollRuns::create(
            $request->company(), $request->user(), $request->type(), $request->period(), (string) $request->validated('payday'),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft created. Check the figures before you submit it.']);

        return to_route('payroll.runs.show', $run);
    }

    public function show(Request $request, PayrollRun $payrollRun): Response
    {
        $company = $this->company($request);
        $only = $this->filter($request, 'only');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'department' => $this->filter($request, 'department'),
            'only' => in_array($only, ['warnings', 'negative'], true) ? $only : null,
        ];
        $items = fn () => $company->hasMany(PayrollItem::class)->where('payroll_run_id', $payrollRun->id);
        $query = $this->search($items(), $filters['search'], ['employee_name', 'list_name', 'employee_number'])
            ->when($filters['department'], fn ($query, $department) => $query->where('department', $department))
            ->when($filters['only'] === 'warnings', fn ($query) => $query->whereJsonLength('warnings', '>', 0))
            ->when($filters['only'] === 'negative', fn ($query) => $query->where('net', '<', 0));

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['list_name', 'gross', 'deductions', 'net'],
            fn (PayrollItem $item) => [
                ...$item->only(['id', 'employee_number', 'department', 'position', 'gross', 'deductions', 'net', 'warnings']),
                'name' => $item->list_name,
            ],
        );

        return Inertia::render('payroll/show', [
            'run' => [
                ...$this->summary($payrollRun),
                ...$payrollRun->only(['unrecorded_as', 'unrecorded_days', 'negative_count', 'includes_leave_cash', 'employer_contributions', 'contribution_month']),
                'timing_label' => $payrollRun->contribution_timing->label(),
                'computed_at' => $payrollRun->computed_at?->toIso8601String(),
                'can_delete' => $payrollRun->status === PayrollStatus::Draft && ! PayrollRuns::wasApproved($payrollRun),
            ],
            'items' => $rows,
            'departments' => $items()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'events' => $payrollRun->events()->latest('id')->get()->map(fn (PayrollRunEvent $event) => [
                ...$event->only(['id', 'event', 'reason', 'net']),
                'user' => $event->user_name,
                'at' => $event->created_at?->toIso8601String(),
            ]),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    /**
     * Show one employee's payslip, with the days and adjustments behind it.
     */
    public function item(Request $request, PayrollRun $payrollRun, PayrollItem $payrollItem): Response
    {
        abort_unless($payrollItem->payroll_run_id === $payrollRun->id, 404);

        $company = $this->company($request);
        $order = $company->hasMany(PayrollItem::class)->where('payroll_run_id', $payrollRun->id)
            ->orderBy('list_name')->orderBy('id')->pluck('id')->all();
        $position = (int) array_search($payrollItem->id, $order, true);
        $employee = $payrollItem->employee;

        return Inertia::render('payroll/item', [
            'run' => $this->summary($payrollRun),
            'payslip' => Payslips::present($payrollItem),
            'employeeId' => $employee === null || $employee->trashed() ? null : $employee->id,
            'days' => $payrollItem->days ?? [],
            'warnings' => $payrollItem->warnings ?? [],
            'previous' => $order[$position - 1] ?? null,
            'next' => $order[$position + 1] ?? null,
            'adjustments' => $payrollRun->adjustments()->where('employee_id', $payrollItem->employee_id)->orderBy('id')->get()
                ->map(fn (PayrollAdjustment $adjustment) => [
                    ...$adjustment->only(['id', 'label', 'amount', 'payroll_loan_id']),
                    'kind' => $adjustment->kind->value,
                    'tax_label' => $adjustment->tax_treatment?->label(),
                ]),
            'loans' => $payrollRun->status === PayrollStatus::Draft && $payrollRun->type === PayrollRunType::Regular
                ? $this->loans($company, $payrollRun, $payrollItem) : [],
            'taxTreatments' => TaxTreatment::options(),
        ]);
    }

    public function update(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        /** @var array{unrecorded_as?: string|null, includes_leave_cash?: bool, payday?: string} $values */
        $values = $request->validate([
            'unrecorded_as' => ['sometimes', 'nullable', Rule::in(['worked', 'absent'])],
            'includes_leave_cash' => ['sometimes', 'boolean'],
            'payday' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:'.$payrollRun->period_start, 'before:'.PayPeriods::today()->addYear()->toDateString()],
        ]);

        PayrollRuns::recompute($payrollRun, fn (PayrollRun $run) => $run->forceFill($values));

        return $this->backWithToast('Figures updated.');
    }

    public function submit(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::submit($payrollRun, $request->user());

        return $this->backWithToast('Payroll submitted for approval.');
    }

    public function sendBack(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::sendBack($payrollRun, $request->user(), $this->reason($request));

        return $this->backWithToast('Payroll sent back to draft.');
    }

    public function approve(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::approve($payrollRun, $request->user());

        return $this->backWithToast('Payroll approved. The payslips are ready.');
    }

    public function pay(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::pay($payrollRun, $request->user());

        return $this->backWithToast('Payroll marked as paid.');
    }

    public function reopen(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::reopen($payrollRun, $request->user(), $this->reason($request));

        return $this->backWithToast('Payroll reopened. Loan deductions were put back.');
    }

    public function destroy(PayrollRun $payrollRun): RedirectResponse
    {
        PayrollRuns::delete($payrollRun);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft deleted.']);

        return to_route('payroll.runs.index');
    }

    private function reason(Request $request): string
    {
        /** @var array{note: string} $values */
        $values = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Write a short reason.']);

        return $values['note'];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PayrollRun $run): array
    {
        return [
            ...$run->only(['id', 'period_start', 'period_end', 'payday', 'headcount', 'warning_count', 'gross', 'deductions', 'net']),
            'type' => $run->type->value,
            'type_label' => $run->type->label(),
            'status' => $run->status->value,
            'status_label' => $run->status->label(),
        ];
    }

    /**
     * Get the loans that could be deducted, also those left for later.
     *
     * @return list<array<string, mixed>>
     */
    private function loans(Company $company, PayrollRun $run, PayrollItem $item): array
    {
        $deferred = $run->adjustments()->where('employee_id', $item->employee_id)
            ->where('kind', AdjustmentKind::DeferLoan)->pluck('id', 'payroll_loan_id');

        return array_values($company->hasMany(PayrollLoan::class)
            ->where('employee_id', $item->employee_id)->where('balance', '>', 0)->where('is_paused', false)
            ->where('starts_on', '<=', $run->payday)->orderBy('id')->get()
            ->map(fn (PayrollLoan $loan) => [
                'id' => $loan->id, 'name' => $loan->name(), 'balance' => $loan->balance, 'amortization' => $loan->amortization,
                'deferral_id' => $deferred->get($loan->id),
            ])->all());
    }
}
