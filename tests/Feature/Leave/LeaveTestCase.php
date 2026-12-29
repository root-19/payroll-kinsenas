<?php

namespace Tests\Feature\Leave;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\Leave\BalanceSummary;
use App\Support\Leave\LeaveBalances;
use Tests\Feature\Employees\EmployeeTestCase;

abstract class LeaveTestCase extends EmployeeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A Monday.
        $this->travelTo('2026-06-01 09:00:00');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function type(string $name = 'Vacation Leave', array $attributes = []): LeaveType
    {
        return LeaveType::factory()->create([
            'company_id' => $this->company->id, 'name' => $name, 'balance_basis' => 'yearly', 'counts_calendar_days' => false,
            'eligibility' => 'regular', 'first_year' => 'full', 'unused_policy' => 'forfeit', ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function balance(Employee $employee, LeaveType $type, float $days = 5, int $year = 2026, array $attributes = []): LeaveBalance
    {
        return LeaveBalance::query()->create([
            'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'leave_type_id' => $type->id,
            'year' => $year, 'entitlement' => $days, ...$attributes,
        ]);
    }

    protected function summary(Employee $employee, LeaveType $type, int $year = 2026): BalanceSummary
    {
        return LeaveBalances::forYear($employee->company, $year, [$employee->id])[$employee->id][$type->id];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function filing(Employee $employee, LeaveType $type, string $start, ?string $end = null, array $changes = []): array
    {
        return ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $end ?? $start, ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function filed(Employee $employee, LeaveType $type, string $start, ?string $end = null, array $changes = []): LeaveRequest
    {
        $this->post(route('leave.requests.store'), $this->filing($employee, $type, $start, $end, $changes))->assertSessionHasNoErrors();

        return LeaveRequest::query()->latest('id')->firstOrFail();
    }

    protected function approved(Employee $employee, LeaveType $type, string $start, ?string $end = null): LeaveRequest
    {
        $request = $this->filed($employee, $type, $start, $end);
        $this->post(route('leave.requests.approve', $request))->assertSessionHasNoErrors();

        return $request->refresh();
    }
}
