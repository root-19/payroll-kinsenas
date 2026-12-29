<?php

namespace App\Http\Controllers\Portal;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\Leave\BalanceSummary;
use App\Support\Leave\LeaveBalances;
use App\Support\Leave\LeaveSetup;
use App\Support\PayPeriods;

trait ShowsLeaveBalances
{
    /**
     * Get this year's balance of each leave type that has one.
     *
     * @return list<array<string, mixed>>
     */
    protected function balances(Employee $employee): array
    {
        $year = PayPeriods::today()->year;
        $balances = LeaveBalances::forYear($employee->company, $year, [$employee->id])[$employee->id] ?? [];

        return array_values(LeaveSetup::types($employee->company)->map(fn (LeaveType $type) => [
            'id' => $type->id,
            'name' => $type->name,
            ...($balances[$type->id] ?? new BalanceSummary($year))->toArray(),
        ])->all());
    }
}
