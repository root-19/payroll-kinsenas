<?php

namespace Tests\Feature\Portal;

use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;

class PortalPayslipTest extends PortalTestCase
{
    private Employee $ana;

    private Employee $ben;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->employee(['first_name' => 'Ana']);
        $this->ben = $this->employee(['first_name' => 'Ben']);
        $this->login = $this->login($this->ana);
    }

    public function test_only_own_payslips_of_approved_payrolls_are_listed(): void
    {
        $this->payslip($this->ana, 'draft', '04');
        $this->payslip($this->ana, 'submitted', '05');
        $approved = $this->payslip($this->ana, 'approved', '02', '15200.25');
        $paid = $this->payslip($this->ana, 'paid', '03', '16300.50');
        $this->payslip($this->ben, 'paid', '01', '99999.99');

        $this->signIn($this->login)->get(route('portal.payslips.index'))->assertOk()->assertDontSee('99999.99')
            ->assertInertia(fn ($page) => $page->component('portal/payslips')->has('payslips.data', 2)
                ->where('payslips.data.0.id', $paid->id)->where('payslips.data.0.net', '16300.50')
                ->where('payslips.data.1.id', $approved->id));
        $this->get(route('portal.dashboard'))->assertInertia(fn ($page) => $page->where('payslip.id', $paid->id));
    }

    public function test_without_payslips_the_pages_say_so(): void
    {
        $this->payslip($this->ana, 'draft', '04');

        $this->signIn($this->login)->get(route('portal.payslips.index'))->assertInertia(fn ($page) => $page->has('payslips.data', 0));
        $this->get(route('portal.dashboard'))->assertInertia(fn ($page) => $page->where('payslip', null));
    }

    public function test_only_own_approved_payslips_can_be_opened_and_downloaded(): void
    {
        $approved = $this->payslip($this->ana, 'approved', '02');
        $this->signIn($this->login)->get(route('portal.payslips.download', $approved->id))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('portal.payslips.show', $approved->id))->assertOk()
            ->assertInertia(fn ($page) => $page->component('portal/payslip-show')->where('payslip.id', $approved->id)->where('payslip.totals.net', '12000.00'));

        $colleague = $this->payslip($this->ben, 'paid', '03');
        $stranger = $this->payslip(Employee::factory()->create(['company_id' => $this->otherCompany->id]), 'paid', '03');

        foreach ([$colleague, $stranger, $this->payslip($this->ana, 'draft', '04'), $this->payslip($this->ana, 'submitted', '05')] as $item) {
            $this->get(route('portal.payslips.show', $item->id))->assertNotFound();
            $this->get(route('portal.payslips.download', $item->id))->assertNotFound();
        }
    }

    private function payslip(Employee $employee, string $status, string $month, string $net = '12000.00'): PayrollItem
    {
        $run = PayrollRun::query()->where(['company_id' => $employee->company_id, 'period_start' => "2026-{$month}-01"])->first() ?? new PayrollRun;
        $run->forceFill([
            'company_id' => $employee->company_id, 'type' => 'regular', 'frequency' => 'semi_monthly',
            'period_start' => "2026-{$month}-01", 'period_end' => "2026-{$month}-15", 'payday' => "2026-{$month}-20",
            'contribution_month' => "2026-{$month}", 'contribution_timing' => 'split', 'status' => $status,
        ])->save();

        $item = new PayrollItem;
        $item->forceFill([
            'company_id' => $employee->company_id, 'payroll_run_id' => $run->id, 'employee_id' => $employee->id,
            'employee_number' => $employee->employee_number, 'employee_name' => $employee->fullName(), 'list_name' => $employee->listName(),
            'salary_type' => 'monthly', 'monthly_rate' => '25000', 'daily_rate' => '958.47', 'hourly_rate' => '119.81',
            'work_days_per_year' => '313', 'gross' => $net, 'net' => $net,
        ])->save();

        return $item;
    }
}
