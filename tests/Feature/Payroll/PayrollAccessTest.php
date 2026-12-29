<?php

namespace Tests\Feature\Payroll;

use App\Models\Employee;
use App\Models\PayrollLoan;
use App\Models\PayrollPayItem;
use App\Models\PayrollRun;
use App\Models\PayrollSchedule;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

class PayrollAccessTest extends PayrollTestCase
{
    public function test_payslip_files_exist_only_for_approved_payrolls(): void
    {
        $employee = $this->worker(['last_name' => 'Peña']);
        $run = $this->draft();
        $pdf = fn () => $this->get(route('payroll.runs.payslip', [$run, $this->itemOf($run, $employee)]));

        $pdf()->assertNotFound();
        $this->step($run, 'submit');
        $pdf()->assertNotFound();
        $this->step($run, 'approve');
        $response = $pdf()->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->step($run, 'reopen', ['note' => 'Wrong hours']);
        $pdf()->assertNotFound();
    }

    public function test_another_companys_payroll_is_not_found(): void
    {
        $employee = $this->worker();
        $loan = $this->loan($employee);
        $payItem = PayrollPayItem::query()->forceCreate([
            'company_id' => $this->company->id, 'employee_id' => $employee->id, 'kind' => 'allowance', 'label' => 'Rice', 'amount' => '100',
            'tax_treatment' => 'taxable', 'is_recurring' => true, 'starts_on' => '2026-01-01',
        ]);
        $run = $this->approve($this->draft());
        $item = $this->itemOf($run, $employee);

        $owner = User::query()->findOrFail($this->otherCompany->owner_id);
        $this->actingAs($owner);
        PayrollSchedule::factory()->for($this->otherCompany)->create();

        foreach ([
            ['get', 'runs.show', $run], ['get', 'runs.item', [$run, $item]], ['get', 'runs.payslip', [$run, $item]],
            ['patch', 'runs.update', $run], ['delete', 'runs.destroy', $run], ['post', 'runs.submit', $run], ['post', 'runs.approve', $run],
            ['post', 'runs.pay', $run], ['post', 'runs.reopen', $run], ['post', 'runs.adjustments.store', [$run, $item]],
            ['get', 'loans.show', $loan], ['patch', 'loans.update', $loan], ['delete', 'loans.destroy', $loan], ['post', 'loans.payment', $loan],
            ['patch', 'pay-items.update', $payItem], ['delete', 'pay-items.destroy', $payItem], ['put', 'settings.employee', $employee],
        ] as [$method, $route, $parameters]) {
            $this->{$method}(route("payroll.{$route}", $parameters))->assertNotFound();
        }

        foreach (['runs' => 'runs', 'loans' => 'loans', 'pay-items' => 'items'] as $page => $prop) {
            $this->get(route("payroll.{$page}.index"))->assertOk()->assertInertia(fn (Assert $view) => $view->has("{$prop}.data", 0));
        }

        $this->post(route('payroll.loans.store'), [
            'employee_id' => $employee->id, 'type' => 'cash_advance', 'amount' => '100', 'amortization' => '100', 'starts_on' => '2026-12-01',
        ])->assertSessionHasErrors('employee_id');

        // Their own payroll has nobody from here in it, and can cover the same dates.
        $theirs = $this->draft();
        $this->assertSame(0, $theirs->headcount);
        $this->get(route('payroll.runs.item', [$theirs, $item]))->assertNotFound();
        $this->assertSame(1, PayrollLoan::query()->count());
    }

    public function test_an_item_or_loan_of_someone_else_cannot_be_mixed_in(): void
    {
        $ana = $this->worker();
        $ben = $this->worker();
        $loan = $this->loan($ben);
        $run = $this->draft();

        $this->adjust($run, $ana, ['kind' => 'defer_loan', 'payroll_loan_id' => $loan->id])->assertNotFound();
        $second = $this->draft(self::SECOND, '2026-12-31');
        $this->get(route('payroll.runs.item', [$second, $this->itemOf($run, $ana)]))->assertNotFound();
    }

    public function test_only_the_owner_sees_payroll(): void
    {
        $run = $this->draft();
        $member = User::factory()->create();
        $member->company()->associate($this->company)->save();
        $this->actingAs($member);

        foreach ([route('payroll.runs.index'), route('payroll.runs.show', $run), route('payroll.loans.index'), route('payroll.pay-items.index'), route('payroll.settings.edit')] as $url) {
            $this->assertContains($this->get($url)->status(), [302, 403, 404]);
        }

        $this->step($run, 'submit');
        $this->assertSame('draft', $run->status->value);
        auth()->logout();
        $this->get(route('payroll.runs.index'))->assertRedirect(route('login'));
    }

    public function test_pages_work_before_the_tables_exist(): void
    {
        $employee = $this->employee();

        foreach (['payroll_loan_entries', 'payroll_lines', 'payroll_items', 'payroll_adjustments', 'payroll_run_events', 'payroll_runs', 'payroll_loans', 'payroll_pay_items', 'payroll_profiles', 'payroll_settings'] as $table) {
            Schema::drop($table);
        }

        foreach (['runs.index', 'runs.create', 'loans.index', 'pay-items.index', 'settings.edit'] as $route) {
            $this->get(route("payroll.{$route}"))->assertOk()->assertInertia(fn (Assert $page) => $page->component('payroll/not-ready'));
        }

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('approved.month', null)->where('payroll.headcount', 1));
        $this->get(route('employees.show', $employee))->assertOk();
    }

    public function test_settings_and_pay_rules_are_saved(): void
    {
        $employee = $this->worker();
        $this->get(route('payroll.settings.edit'))->assertInertia(
            fn (Assert $page) => $page->component('payroll/settings')->where('timing', 'split')->where('isSaved', false)->has('employees.data', 1),
        );
        $this->put(route('payroll.settings.update'), ['contribution_timing' => 'never'])->assertSessionHasErrors('contribution_timing');
        $this->put(route('payroll.settings.employee', $employee), ['is_minimum_wage_earner' => true, 'earns_premiums' => true])->assertSessionHasNoErrors();
        $run = $this->draft();

        $this->assertTrue($this->itemOf($run, $employee)->is_minimum_wage_earner);
        $this->assertSame('0.00', $this->itemOf($run, $employee)->withholding_tax);
    }

    public function test_the_dashboard_shows_approved_figures_and_otherwise_estimates(): void
    {
        $employee = $this->worker();
        $run = $this->draft();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('approved.month', null)->where('approved.costs.11', null)->has('approved.payslips', 0)
            ->where('cutoffs.0.isApproved', false));

        $this->approve($run);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('approved.month', ['runs' => 1, 'gross' => $run->gross, 'deductions' => $run->deductions, 'net' => $run->net])
            ->where('approved.costs.11', $run->gross)->where('approved.costs.10', null)
            ->where('approved.payslips.0.employeeId', $employee->id)->where('approved.payslips.0.net', $run->net)
            ->where('approved.payslips.0.other', '0.00')
            ->where('cutoffs.0.isApproved', true)->where('cutoffs.0.net', $run->net)->where('cutoffs.1.isApproved', false));
    }

    public function test_employees_of_the_run_are_only_those_employed_in_the_period(): void
    {
        $this->worker(['date_hired' => '2026-12-20'], '2026-11-30');
        $this->worker(['end_date' => '2026-11-30', 'status' => 'resigned'], '2026-11-30');
        $hired = $this->worker(['date_hired' => '2026-12-10']);
        $left = $this->worker(['end_date' => '2026-12-04', 'status' => 'resigned'], '2026-12-04');
        $run = $this->draft();

        $this->assertSame(2, $run->headcount);
        // Four workdays each: 10, 11, 14, 15 and 1 to 4 December.
        $this->assertSame('4000.00', $this->linesOf($run, $hired)['basic']);
        $this->assertSame('4000.00', $this->linesOf($run, $left)['basic']);
        $this->assertSame(0, PayrollRun::query()->where('company_id', $this->otherCompany->id)->count());
        $this->assertSame(4, Employee::query()->count());
    }
}
