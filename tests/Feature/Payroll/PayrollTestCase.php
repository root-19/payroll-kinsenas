<?php

namespace Tests\Feature\Payroll;

use App\Enums\OvertimeStatus;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollLoan;
use App\Models\PayrollRun;
use App\Models\PayrollSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Attendance\AttendanceTestCase;

/**
 * Paid on the 15th and the last day of the month. The day shift is 8 AM to
 * 5 PM, Monday to Friday, so 1 to 15 December 2026 has 11 workdays.
 */
abstract class PayrollTestCase extends AttendanceTestCase
{
    protected const string FIRST = '2026-12-01';

    protected const string SECOND = '2026-12-16';

    /** 1,000 a day and 125 an hour with 313 paid days per year. */
    protected const string MONTHLY = '26083.33';

    protected function setUp(): void
    {
        parent::setUp();

        PayrollSchedule::factory()->for($this->company)->create();
    }

    /**
     * Someone who was present on every workday from 1 to 15 December.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function worker(array $attributes = [], string $until = '2026-12-15'): Employee
    {
        $employee = $this->onShift(['basic_pay' => self::MONTHLY, 'work_days_per_year' => '313', ...$attributes]);
        $this->present11($employee, $until);

        return $employee;
    }

    protected function present11(Employee $employee, string $until = '2026-12-15'): void
    {
        for ($date = CarbonImmutable::parse(max(self::FIRST, $employee->date_hired->toDateString())); $date->toDateString() <= $until; $date = $date->addDay()) {
            if ($date->isWeekday()) {
                $this->record($date->toDateString(), [$employee->id => $this->present()])->assertSessionHasNoErrors();
            }
        }
    }

    protected function approveOvertime(Employee $employee, string $date): void
    {
        $this->recordOf($employee, $date)->forceFill(['overtime_status' => OvertimeStatus::Approved])->save();
    }

    protected function draft(string $period = self::FIRST, string $payday = '2026-12-15'): PayrollRun
    {
        $this->post(route('payroll.runs.store'), ['type' => 'regular', 'period' => $period, 'payday' => $payday])->assertSessionHasNoErrors();

        return PayrollRun::query()->latest('id')->firstOrFail();
    }

    protected function draftOf13th(string $payday = '2026-12-24'): PayrollRun
    {
        $this->post(route('payroll.runs.store'), ['type' => 'thirteenth_month', 'payday' => $payday])->assertSessionHasNoErrors();

        return PayrollRun::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return TestResponse<Response>
     */
    protected function step(PayrollRun $run, string $step, array $values = []): TestResponse
    {
        $response = $this->from(route('payroll.runs.show', $run))->post(route("payroll.runs.{$step}", $run), $values);
        $run->refresh();

        return $response;
    }

    protected function approve(PayrollRun $run): PayrollRun
    {
        $this->step($run, 'submit')->assertSessionHasNoErrors();
        $this->step($run, 'approve')->assertSessionHasNoErrors();

        return $run;
    }

    protected function itemOf(PayrollRun $run, Employee $employee): PayrollItem
    {
        return $run->items()->where('employee_id', $employee->id)->firstOrFail();
    }

    /**
     * @return array<string, string> Amounts by code
     */
    protected function linesOf(PayrollRun $run, Employee $employee): array
    {
        return $this->itemOf($run, $employee)->lines()->pluck('amount', 'code')->all();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function loan(Employee $employee, array $values = []): PayrollLoan
    {
        $this->post(route('payroll.loans.store'), [
            'employee_id' => $employee->id, 'type' => 'cash_advance', 'amount' => '1,500.00', 'amortization' => '1000',
            'starts_on' => '2026-12-01', ...$values,
        ])->assertSessionHasNoErrors();

        return PayrollLoan::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return TestResponse<Response>
     */
    protected function adjust(PayrollRun $run, Employee $employee, array $values): TestResponse
    {
        return $this->post(route('payroll.runs.adjustments.store', [$run, $this->itemOf($run, $employee)]), $values);
    }
}
