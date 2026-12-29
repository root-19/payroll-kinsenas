<?php

namespace App\Support\Payroll;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Models\PayrollLine;
use App\Models\PayrollLoan;
use App\Models\PayrollLoanEntry;
use App\Models\PayrollRun;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes loan balances. Every change writes a ledger entry, and the loan is
 * locked meanwhile, so the balance is always the amount less the entries.
 */
final class LoanLedger
{
    /**
     * @param  array<string, mixed>  $values
     */
    public static function open(int $companyId, array $values): PayrollLoan
    {
        return DB::transaction(function () use ($companyId, $values): PayrollLoan {
            $loan = (new PayrollLoan)->fill($values);
            $loan->forceFill(['company_id' => $companyId, 'balance' => $loan->amount])->save();
            self::note($loan, AuditAction::Added, 'Added');

            return $loan;
        });
    }

    /**
     * @param  array<string, mixed>  $values  Never the amount or balance
     */
    public static function change(PayrollLoan $loan, array $values): void
    {
        DB::transaction(function () use ($loan, $values): void {
            $loan->update($values);
            self::note($loan, AuditAction::Changed, 'Changed');
        });
    }

    public static function delete(PayrollLoan $loan): void
    {
        DB::transaction(function () use ($loan): void {
            $loan->delete();
            self::note($loan, AuditAction::Deleted, 'Deleted');
        });
    }

    private static function note(PayrollLoan $loan, AuditAction $action, string $verb): void
    {
        Audit::record(AuditModule::Payroll, $action, "{$verb} a loan of {$loan->employee->fullName()}: {$loan->type->label()}.", $loan);
    }

    /**
     * Take the loan deductions of an approved payroll off the balances.
     */
    public static function deduct(PayrollRun $run): void
    {
        foreach (self::deductions($run) as $loanId => $amount) {
            self::post($loanId, 'deduction', $amount, $run->payday, $run, 'Payroll deduction');
        }
    }

    /**
     * Put back what a payroll took, when it is reopened.
     */
    public static function restore(PayrollRun $run, string $reason): void
    {
        foreach (self::deductions($run) as $loanId => $amount) {
            self::post($loanId, 'reversal', bcmul($amount, '-1', 2), PayPeriods::today()->toDateString(), $run, 'Payroll reopened: '.$reason);
        }
    }

    /**
     * Record money the employee paid back outside payroll.
     *
     * @param  numeric-string  $amount
     */
    public static function pay(PayrollLoan $loan, string $amount, string $date, ?string $note): void
    {
        DB::transaction(function () use ($loan, $amount, $date, $note): void {
            self::post($loan->id, 'payment', $amount, $date, null, $note);
            self::note($loan, AuditAction::Changed, 'Recorded a payment on');
        });
    }

    /**
     * @return array<int, numeric-string> By loan ID
     */
    private static function deductions(PayrollRun $run): array
    {
        $totals = [];
        // The same order everywhere, so that two payrolls cannot wait for each
        // other's locks.
        $lines = PayrollLine::query()->where('company_id', $run->company_id)
            ->whereIn('payroll_item_id', $run->items()->select('id'))
            ->whereNotNull('payroll_loan_id')
            ->orderBy('payroll_loan_id')
            ->get(['id', 'payroll_loan_id', 'amount']);

        foreach ($lines as $line) {
            $id = (int) $line->payroll_loan_id;
            $totals[$id] = bcadd($totals[$id] ?? '0', $line->amount, 2);
        }

        return $totals;
    }

    /**
     * @param  numeric-string  $amount
     */
    private static function post(int $loanId, string $kind, string $amount, string $date, ?PayrollRun $run, ?string $note): void
    {
        $loan = PayrollLoan::query()->lockForUpdate()->findOrFail($loanId);
        $balance = Money::minus($loan->balance, $amount);

        if (bccomp($balance, '0', 2) < 0) {
            throw ValidationException::withMessages([
                'amount' => "{$loan->name()} has only ".Money::format($loan->balance).' left to pay.',
            ]);
        }

        $loan->forceFill(['balance' => $balance])->save();
        (new PayrollLoanEntry)->forceFill([
            'company_id' => $loan->company_id, 'payroll_loan_id' => $loan->id, 'payroll_run_id' => $run?->id,
            'kind' => $kind, 'entry_date' => $date, 'amount' => $amount, 'balance_after' => $balance,
            'note' => $note === null ? null : mb_substr($note, 0, 200),
        ])->save();
    }
}
