<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\AdjustmentKind;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\AdjustmentRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollLoan;
use App\Models\PayrollRun;
use App\Support\Payroll\PayrollRuns;
use Illuminate\Http\RedirectResponse;

/**
 * Changes made by hand to one employee's pay in a draft.
 */
class PayrollAdjustmentController extends Controller
{
    use ShowsToasts;

    public function store(AdjustmentRequest $request, PayrollRun $payrollRun, PayrollItem $payrollItem): RedirectResponse
    {
        $employeeId = $payrollItem->employee_id;
        abort_if($payrollItem->payroll_run_id !== $payrollRun->id || $employeeId === null, 404);

        $company = $request->company();
        $values = $request->validated();
        $kind = AdjustmentKind::from($values['kind']);

        if ($kind === AdjustmentKind::DeferLoan) {
            $company->hasMany(PayrollLoan::class)->where('employee_id', $employeeId)->findOrFail($values['payroll_loan_id']);
        }

        PayrollRuns::recompute($payrollRun, function (PayrollRun $run) use ($company, $employeeId, $values, $kind): void {
            $adjustment = [
                'company_id' => $company->id, 'payroll_run_id' => $run->id, 'employee_id' => $employeeId, 'kind' => $kind,
                'payroll_loan_id' => $kind === AdjustmentKind::DeferLoan ? $values['payroll_loan_id'] : null,
            ];

            // Leaving something for later twice changes nothing.
            if (in_array($kind, [AdjustmentKind::DeferLoan, AdjustmentKind::DeferContributions], true)
                && PayrollAdjustment::query()->where($adjustment)->exists()) {
                return;
            }

            (new PayrollAdjustment)->forceFill([
                ...$adjustment,
                'label' => $values['label'] ?? null,
                'amount' => $values['amount'] ?? '0',
                'tax_treatment' => $kind === AdjustmentKind::Earning ? $values['tax_treatment'] : null,
            ])->save();
        }, "Adjusted the pay of {$payrollItem->employee_name} in");

        return $this->toItem($payrollRun, $employeeId, 'Adjustment saved and figures updated.');
    }

    public function destroy(PayrollRun $payrollRun, PayrollAdjustment $payrollAdjustment): RedirectResponse
    {
        abort_unless($payrollAdjustment->payroll_run_id === $payrollRun->id, 404);

        $name = $payrollRun->items()->where('employee_id', $payrollAdjustment->employee_id)->value('employee_name');
        PayrollRuns::recompute($payrollRun, fn () => $payrollAdjustment->delete(), "Removed an adjustment of {$name} in");

        return $this->toItem($payrollRun, $payrollAdjustment->employee_id, 'Adjustment removed and figures updated.');
    }

    /**
     * Working the payroll out again gives every row a new ID, so going back to
     * the old address would find nothing.
     */
    private function toItem(PayrollRun $run, int $employeeId, string $message): RedirectResponse
    {
        $item = $run->items()->where('employee_id', $employeeId)->first();

        return $this->backWithToast($message)->setTargetUrl(
            $item === null ? route('payroll.runs.show', $run) : route('payroll.runs.item', [$run, $item]),
        );
    }
}
