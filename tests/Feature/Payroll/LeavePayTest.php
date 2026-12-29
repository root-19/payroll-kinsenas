<?php

namespace Tests\Feature\Payroll;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LeaveYearClosing;
use App\Models\LeaveYearClosingLine;

class LeavePayTest extends PayrollTestCase
{
    public function test_approved_leave_is_paid_or_not_whatever_attendance_says(): void
    {
        $paid = $this->worker(until: '2026-12-14');
        $unpaid = $this->worker(until: '2026-12-14');
        $this->leave($paid, true);
        $this->leave($unpaid, false);
        // Attendance contradicts the approved leave.
        $this->record('2026-12-15', [$unpaid->id => $this->present()]);
        $run = $this->draft();

        $this->assertSame(0, $run->unrecorded_days);
        $this->assertSame('13041.67', $this->itemOf($run, $paid)->basic_earned);
        $this->assertSame('12041.67', $this->itemOf($run, $unpaid)->basic_earned);
        $this->assertStringContainsString('attendance says something else', implode(' ', $this->itemOf($run, $unpaid)->warnings ?? []));
    }

    public function test_unused_leave_in_cash_is_paid_once(): void
    {
        $employee = $this->worker();
        $closing = LeaveYearClosing::query()->create(['company_id' => $this->company->id, 'year' => 2025]);
        $line = $closing->lines()->create([
            'company_id' => $this->company->id, 'employee_id' => $employee->id, 'leave_type_id' => $this->type()->id,
            'unused_days' => 2.5, 'carried_days' => 0, 'cash_days' => 2.5, 'forfeited_days' => 0, 'policy' => 'cash',
        ]);
        $run = $this->draft();

        $this->assertContains('2500.00', $this->linesOf($run, $employee));
        $this->assertNull($this->paidAt($line));
        $this->approve($run);
        $this->assertNotNull($this->paidAt($line));

        $second = $this->draft(self::SECOND, '2026-12-31');
        $this->assertNotContains('2500.00', $this->linesOf($second, $employee));

        $this->step($run, 'reopen', ['note' => 'Pay it later'])->assertSessionHasNoErrors();
        $this->assertNull($this->paidAt($line));
        $this->patch(route('payroll.runs.update', $run), ['includes_leave_cash' => false])->assertSessionHasNoErrors();
        $this->assertNotContains('2500.00', $this->linesOf($run, $employee));
    }

    private function paidAt(LeaveYearClosingLine $line): mixed
    {
        return $line->refresh()->cash_paid_at;
    }

    private function type(bool $isPaid = true): LeaveType
    {
        return LeaveType::factory()->create([
            'company_id' => $this->company->id, 'balance_basis' => 'yearly', 'counts_calendar_days' => false,
            'eligibility' => 'regular', 'first_year' => 'full', 'unused_policy' => 'forfeit', 'is_paid' => $isPaid,
        ]);
    }

    private function leave(Employee $employee, bool $isPaid): void
    {
        $type = $this->type($isPaid);
        LeaveBalance::query()->create([
            'company_id' => $this->company->id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'entitlement' => 5,
        ]);
        $this->post(route('leave.requests.store'), [
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-15', 'end_date' => '2026-12-15',
        ])->assertSessionHasNoErrors();
        $this->post(route('leave.requests.approve', LeaveRequest::query()->latest('id')->firstOrFail()))->assertSessionHasNoErrors();
    }
}
