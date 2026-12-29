<?php

namespace Tests\Feature\Payroll;

use App\Models\PayrollLoan;
use Inertia\Testing\AssertableInertia as Assert;

class LoanTest extends PayrollTestCase
{
    public function test_the_balance_changes_on_approval_and_comes_back_on_reopening(): void
    {
        $employee = $this->worker();
        $loan = $this->loan($employee);
        $run = $this->draft();

        $this->assertSame('1000.00', $this->linesOf($run, $employee)['cash_advance']);
        $this->assertSame('1500.00', $loan->refresh()->balance);

        $this->approve($run);
        $this->assertSame('500.00', $loan->refresh()->balance);

        // The next deduction is only what is left.
        $second = $this->draft(self::SECOND, '2026-12-31');
        $this->assertSame('500.00', $this->linesOf($second, $employee)['cash_advance']);

        $this->step($run, 'reopen', ['note' => 'Wrong hours'])->assertSessionHasNoErrors();
        $this->assertSame('1500.00', $loan->refresh()->balance);

        $this->approve($run);
        $this->assertSame('500.00', $loan->refresh()->balance);
        $this->assertSame(['deduction', 'reversal', 'deduction'], $loan->entries()->orderBy('id')->pluck('kind')->all());
        $this->get(route('payroll.loans.show', $loan))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('payroll/loan')->has('entries.data', 3)->where('entries.data.0.balance_after', '500.00'),
        );
    }

    public function test_payments_never_exceed_the_balance(): void
    {
        $loan = $this->loan($this->worker(until: '2026-11-30'));
        $pay = fn (string $amount) => $this->post(route('payroll.loans.payment', $loan), ['amount' => $amount, 'entry_date' => '2026-12-18']);

        $pay('1500.01')->assertSessionHasErrors('amount');
        $pay('0')->assertSessionHasErrors('amount');
        $pay('1500')->assertSessionHasNoErrors();
        $this->assertSame(['0.00', 'paid'], [$loan->refresh()->balance, $loan->state()]);
        // A loan with a ledger stays.
        $this->delete(route('payroll.loans.destroy', $loan));
        $this->assertModelExists($loan);
    }

    public function test_paused_and_future_loans_are_not_deducted(): void
    {
        $employee = $this->worker();
        $this->loan($employee, ['is_paused' => true]);
        $this->loan($employee, ['type' => 'sss_loan', 'starts_on' => '2026-12-16']);
        $this->loan($employee, ['type' => 'pagibig_loan', 'amortization' => '250']);
        $lines = $this->linesOf($this->draft(), $employee);

        $this->assertSame('250.00', $lines['pagibig_loan']);
        $this->assertArrayNotHasKey('cash_advance', $lines);
        $this->assertArrayNotHasKey('sss_loan', $lines);
    }

    public function test_the_amount_is_fixed_once_saved(): void
    {
        $loan = $this->loan($this->worker(until: '2026-11-30'));
        $change = fn (array $values) => $this->patch(route('payroll.loans.update', $loan), ['amortization' => '300', 'starts_on' => '2026-12-01', ...$values]);

        $change(['amount' => '9', 'balance' => '9', 'employee_id' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['1500.00', '1500.00', '300.00'], [$loan->refresh()->amount, $loan->balance, $loan->amortization]);
        $change(['amortization' => '1500.01'])->assertSessionHasErrors('amortization');
        $this->post(route('payroll.loans.store'), [
            'employee_id' => $loan->employee_id, 'type' => 'company_loan', 'amount' => '100', 'amortization' => '101', 'starts_on' => '2026-12-01',
        ])->assertSessionHasErrors('amortization');
        $this->assertSame(1, PayrollLoan::query()->count());
    }

    public function test_the_list_can_be_filtered(): void
    {
        $this->loan($this->worker(['employee_number' => 'E-9'], '2026-11-30'));
        $list = fn (array $query, int $count) => $this->get(route('payroll.loans.index', $query))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('payroll/loans')->has('loans.data', $count));

        $list(['search' => 'E-9', 'type' => 'cash_advance', 'state' => 'active'], 1);
        $list(['state' => 'paid'], 0);
        $list(['type' => 'sss_loan'], 0);
    }
}
