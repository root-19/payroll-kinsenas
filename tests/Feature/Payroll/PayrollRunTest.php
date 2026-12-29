<?php

namespace Tests\Feature\Payroll;

use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\PayrollPayItem;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Support\MonthlyPay;
use App\Support\Payroll\PayResult;
use App\Support\Payroll\YearToDate;
use Inertia\Testing\AssertableInertia as Assert;

class PayrollRunTest extends PayrollTestCase
{
    /**
     * The same person and days as PayCalculatorTest::test_a_monthly_payslip,
     * worked out by hand there.
     */
    public function test_attendance_becomes_a_payslip(): void
    {
        $employee = $this->worker(until: '2026-12-10');
        $this->record('2026-12-11', [$employee->id => $this->present('08:30', '19:00')]);
        $this->approveOvertime($employee, '2026-12-11');
        $this->record('2026-12-14', [$employee->id => $this->present('08:00', '16:00')]);
        $this->record('2026-12-15', [$employee->id => ['status' => 'absent']]);

        $run = $this->draft();

        $this->assertEquals([
            'basic' => '13041.67', 'overtime' => '312.50', 'absence' => '1000.00', 'late' => '62.50', 'undertime' => '125.00',
            'sss' => '500.00', 'mpf' => '150.00', 'philhealth' => '326.04', 'pagibig' => '100.00', 'withholding_tax' => '101.04',
        ], $this->linesOf($run, $employee));
        $this->assertSame(['13354.17', '10989.59'], [$run->gross, $run->net]);

        $this->get(route('payroll.runs.show', $run))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('payroll/show')->where('run.net', '10989.59')->where('items.data.0.net', '10989.59')->has('events', 1));
        $this->get(route('payroll.runs.item', [$run, $this->itemOf($run, $employee)]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('payroll/item')->where('payslip.totals.net', '10989.59')->has('days', 15)
            ->where('days.10.late', 30)->where('days.10.overtime', 120)->where('payslip.year_to_date', null));
    }

    public function test_unapproved_overtime_is_not_paid_and_makes_a_submitted_payroll_stale_once_approved(): void
    {
        $employee = $this->worker(until: '2026-12-14');
        $this->record('2026-12-15', [$employee->id => $this->present('08:00', '19:00')]);
        $run = $this->draft();

        $this->assertArrayNotHasKey('overtime', $this->linesOf($run, $employee));
        $this->assertStringContainsString('Overtime is waiting for approval', implode(' ', $this->itemOf($run, $employee)->warnings ?? []));

        $this->step($run, 'submit')->assertSessionHasNoErrors();
        $this->approveOvertime($employee, '2026-12-15');
        $this->step($run, 'approve')->assertSessionHasErrors('status');
        $this->assertSame('submitted', $run->status->value);

        $this->step($run, 'send-back', ['note' => 'Overtime was approved late'])->assertSessionHasNoErrors();
        $this->patch(route('payroll.runs.update', $run))->assertSessionHasNoErrors();
        $this->approve($run);
        $this->assertSame('312.50', $this->linesOf($run, $employee)['overtime']);
    }

    public function test_days_without_attendance_need_an_answer_before_submitting(): void
    {
        $employee = $this->worker(until: '2026-12-11');
        $run = $this->draft();

        $this->assertSame(2, $run->unrecorded_days);
        $this->step($run, 'submit')->assertSessionHasErrors('status');

        $this->patch(route('payroll.runs.update', $run), ['unrecorded_as' => 'absent'])->assertSessionHasNoErrors();
        $this->assertSame('2000.00', $this->linesOf($run, $employee)['absence']);
        $this->patch(route('payroll.runs.update', $run), ['unrecorded_as' => 'worked'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('absence', $this->linesOf($run, $employee));
        $this->patch(route('payroll.runs.update', $run), ['unrecorded_as' => 'paid'])->assertSessionHasErrors('unrecorded_as');

        $this->approve($run->refresh());
        // Attendance itself is never filled in.
        $this->assertDatabaseMissing('attendance_records', ['employee_id' => $employee->id, 'work_date' => '2026-12-14']);
    }

    public function test_a_regular_holiday_worked_by_a_daily_paid_employee_is_paid_double(): void
    {
        Holiday::factory()->for($this->company)->create(['date' => '2026-12-08', 'type' => 'regular', 'name' => 'Holiday']);
        $works = $this->worker(['salary_type' => 'daily', 'basic_pay' => '1000']);
        $rests = $this->worker(['salary_type' => 'daily', 'basic_pay' => '1000']);
        $this->record('2026-12-08', [$rests->id => ['status' => 'holiday']])->assertSessionHasNoErrors();
        $run = $this->draft();

        $this->assertSame('12000.00', $this->itemOf($run, $works)->gross);
        $this->assertSame('11000.00', $this->itemOf($run, $rests)->gross);
    }

    public function test_both_contribution_timings_add_up_to_the_monthly_amount(): void
    {
        $month = MonthlyPay::from(self::MONTHLY, '2026-12-31');
        $expected = [
            'sss_employee' => bcsub($month->sss, $month->mpf, 2), 'mpf_employee' => $month->mpf,
            'philhealth_employee' => $month->philHealth, 'pagibig_employee' => $month->pagIbig,
            'sss_employer' => $month->sssEmployer, 'mpf_employer' => $month->mpfEmployer, 'sss_ec' => $month->sssEc,
            'philhealth_employer' => $month->philHealthEmployer, 'pagibig_employer' => $month->pagIbigEmployer,
        ];
        ksort($expected);

        foreach (['split', 'first', 'last'] as $timing) {
            PayrollRun::query()->delete();
            $this->put(route('payroll.settings.update'), ['contribution_timing' => $timing])->assertSessionHasNoErrors();
            $employee = $this->worker();
            $first = $this->draft();
            $first->unrecorded_days > 0 && $this->patch(route('payroll.runs.update', $first), ['unrecorded_as' => 'worked']);
            $this->approve($first->refresh());
            $second = $this->draft(self::SECOND, '2026-12-31');
            $this->patch(route('payroll.runs.update', $second), ['unrecorded_as' => 'worked'])->assertSessionHasNoErrors();
            $this->approve($second->refresh());

            $taken = YearToDate::contributionsOf($this->company, '2026-12')[$employee->id];
            ksort($taken);
            $this->assertEquals($expected, $taken, $timing);
            $this->assertCount(count($expected), PayResult::CONTRIBUTIONS);

            $inFirst = $this->itemOf($first, $employee)->philhealth_employee;
            $this->assertSame(['split' => '326.04', 'first' => '652.08', 'last' => '0.00'][$timing], $inFirst);
        }

        $this->assertSame('last', PayrollSetting::timingFor($this->company)->value);
    }

    public function test_allowances_and_one_off_bonuses_are_added_with_their_tax_treatment(): void
    {
        $employee = $this->worker();
        $item = fn (array $values) => $this->post(route('payroll.pay-items.store'), [
            'employee_id' => $employee->id, 'kind' => 'allowance', 'label' => 'Transport', 'amount' => '1,000', 'tax_treatment' => 'taxable',
            'is_recurring' => true, 'starts_on' => '2026-11-01', ...$values,
        ])->assertSessionHasNoErrors();
        $item([]);
        $item(['label' => 'Rice', 'amount' => '500', 'tax_treatment' => 'non_taxable', 'ends_on' => '2026-12-31']);
        $item(['label' => 'Ended', 'ends_on' => '2026-11-30']);
        $item(['label' => 'Bonus', 'kind' => 'bonus', 'amount' => '5000', 'tax_treatment' => 'benefit', 'is_recurring' => false, 'starts_on' => '2026-12-10']);
        $item(['label' => 'Later bonus', 'kind' => 'bonus', 'is_recurring' => false, 'starts_on' => '2026-12-20']);

        $run = $this->draft();
        $row = $this->itemOf($run, $employee);

        // 13,041.67 + 1,000 + 500 + 5,000
        $this->assertSame('19541.67', $row->gross);
        $this->assertSame('5000.00', $row->benefits);
        // 13,041.67 + 1,000 - 650 - 326.04 - 100
        $this->assertSame('12965.63', $row->taxable);
        $this->assertSame(5, PayrollPayItem::query()->where('company_id', $this->company->id)->count());
    }

    public function test_manual_adjustments_stay_when_a_draft_is_worked_out_again(): void
    {
        $employee = $this->worker();
        $run = $this->draft();
        $net = $run->net;

        $this->adjust($run, $employee, ['kind' => 'earning', 'label' => 'Referral', 'amount' => '750', 'tax_treatment' => 'non_taxable'])
            ->assertRedirect(route('payroll.runs.item', [$run, $this->itemOf($run, $employee)]));
        $this->adjust($run, $employee, ['kind' => 'deduction', 'label' => 'Uniform', 'amount' => '250'])->assertSessionHasNoErrors();
        $this->adjust($run, $employee, ['kind' => 'earning', 'amount' => '-5'])->assertSessionHasErrors(['label', 'amount', 'tax_treatment']);
        $this->assertSame(bcadd($net, '500', 2), $run->refresh()->net);

        $this->patch(route('payroll.runs.update', $run))->assertSessionHasNoErrors();
        $this->assertSame(bcadd($net, '500', 2), $run->refresh()->net);

        $this->delete(route('payroll.runs.adjustments.destroy', [$run, $run->adjustments()->firstOrFail()]))->assertSessionHasNoErrors();
        $this->assertSame(bcsub($net, '250', 2), $run->refresh()->net);

        $this->approve($run);
        $this->adjust($run, $employee, ['kind' => 'deduction', 'label' => 'Late change', 'amount' => '1'])->assertSessionHasErrors('status');
    }

    public function test_approved_figures_never_change_when_records_do(): void
    {
        $employee = $this->worker(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $run = $this->approve($this->draft());
        $before = [$run->only(['gross', 'net', 'company_snapshot']), $this->itemOf($run, $employee)->toArray(), $this->linesOf($run, $employee)];

        $employee->update(['basic_pay' => '99999', 'first_name' => 'Changed', 'salary_type' => 'daily']);
        $this->shift->update(['ends_at' => '20:00']);
        $this->company->forceFill(['name' => 'Renamed', 'work_days_per_year' => '261'])->save();
        $this->record('2026-12-10', [$employee->id => ['status' => 'absent']]);
        config(['statutory.pagibig' => []]);

        $run->refresh();
        $this->assertSame($before, [$run->only(['gross', 'net', 'company_snapshot']), $this->itemOf($run, $employee)->toArray(), $this->linesOf($run, $employee)]);
        $this->patch(route('payroll.runs.update', $run))->assertSessionHasErrors('status');
        $this->get(route('payroll.runs.item', [$run, $this->itemOf($run, $employee)]))
            ->assertInertia(fn (Assert $page) => $page->where('payslip.employee.name', 'Ana Cruz')->where('payslip.year_to_date.gross', '13041.67'));
    }

    public function test_every_step_happens_once_and_in_order(): void
    {
        $this->worker();
        $run = $this->draft();

        $this->step($run, 'approve')->assertSessionHasErrors('status');
        $this->step($run, 'pay')->assertSessionHasErrors('status');
        $this->approve($run);
        $this->step($run, 'approve')->assertSessionHasErrors('status');
        $this->assertSame(1, $run->events()->where('event', 'approved')->count());

        $this->step($run, 'pay')->assertSessionHasNoErrors();
        $this->assertSame('paid', $run->status->value);
        $this->assertSame(['created', 'submitted', 'approved', 'paid'], $run->events()->orderBy('id')->pluck('event')->all());
        // Amounts stay out of the audit log.
        $this->assertFalse(AuditLog::query()->get()->contains(fn (AuditLog $log) => str_contains($log->toJson(), $run->net)));
    }

    public function test_one_payroll_per_period(): void
    {
        $this->worker();
        $this->draft();

        $this->post(route('payroll.runs.store'), ['type' => 'regular', 'period' => self::FIRST, 'payday' => '2026-12-15'])->assertSessionHasErrors('period');
        $this->post(route('payroll.runs.store'), ['type' => 'regular', 'period' => '2026-12-02', 'payday' => '2026-12-15'])->assertSessionHasErrors('period');
        $this->assertSame(1, PayrollRun::query()->count());
    }

    public function test_reopening_needs_a_reason_and_waits_for_later_payrolls(): void
    {
        $this->worker();
        $first = $this->approve($this->draft());
        $second = $this->draft(self::SECOND, '2026-12-31');
        $this->patch(route('payroll.runs.update', $second), ['unrecorded_as' => 'worked']);
        $this->approve($second->refresh());

        $this->step($first, 'reopen', ['note' => ''])->assertSessionHasErrors('note');
        $this->step($first, 'reopen', ['note' => 'Wrong hours'])->assertSessionHasErrors('status');
        $this->step($second, 'reopen', ['note' => 'Wrong hours'])->assertSessionHasNoErrors();
        $this->step($first, 'reopen', ['note' => 'Wrong hours'])->assertSessionHasNoErrors();

        $this->assertSame('draft', $first->status->value);
        $this->assertDatabaseHas('payroll_run_events', ['payroll_run_id' => $first->id, 'event' => 'reopened', 'reason' => 'Wrong hours']);
        // Its record stays.
        $this->delete(route('payroll.runs.destroy', $first))->assertSessionHasErrors('status');
    }

    public function test_deductions_above_the_pay_block_the_payroll_until_they_are_left_for_later(): void
    {
        $employee = $this->worker(until: '2026-11-30');
        $this->record('2026-12-01', [$employee->id => $this->present()]);
        $loan = $this->loan($employee, ['amount' => '5000', 'amortization' => '3000']);
        $run = $this->draft();
        $this->patch(route('payroll.runs.update', $run), ['unrecorded_as' => 'absent']);
        $run->refresh();

        $this->assertSame(1, $run->negative_count);
        $this->assertSame(-1, bccomp($this->itemOf($run, $employee)->net, '0', 2));
        $this->step($run, 'submit')->assertSessionHasErrors('status');

        $this->adjust($run, $employee, ['kind' => 'defer_loan', 'payroll_loan_id' => $loan->id])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('cash_advance', $this->linesOf($run, $employee));
        $this->adjust($run, $employee, ['kind' => 'defer_contributions'])->assertSessionHasNoErrors();
        $this->assertSame(0, $run->refresh()->negative_count);
        $this->approve($run);
        $this->assertSame('5000.00', $loan->refresh()->balance);
    }

    public function test_the_list_can_be_searched_filtered_and_sorted(): void
    {
        $this->worker(['first_name' => 'Ana', 'employee_number' => 'E-77']);
        $this->approve($this->draft());
        $this->draft(self::SECOND, '2026-12-31');
        $list = fn (array $query, int $count) => $this->get(route('payroll.runs.index', $query))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('payroll/index')->has('runs.data', $count));

        $list([], 2)->assertInertia(fn (Assert $page) => $page->where('runs.data.0.period_start', self::SECOND));
        $list(['status' => 'approved'], 1);
        $list(['type' => 'thirteenth_month'], 0);
        $list(['year' => '2025'], 0);
        $list(['search' => 'E-77'], 2);
        $list(['search' => 'nobody'], 0);
    }

    public function test_the_form_starts_at_the_current_cut_off(): void
    {
        $this->get(route('payroll.runs.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('payroll/create')
            ->where('hasSchedule', true)->where('periods.0.start', self::SECOND)->where('periods.0.payday', '2026-12-31')
            ->where('periods.1.start', self::FIRST)->where('thirteenthPayday', '2026-12-24'));
        $this->assertSame(0, PayrollRun::query()->count());
    }
}
