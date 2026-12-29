<?php

namespace App\Http\Controllers\Leave;

use App\Models\Company;
use App\Support\PayPeriods;
use Illuminate\Http\Request;

trait ChoosesYear
{
    /**
     * Get the year from the address bar, or this year.
     */
    protected function year(Request $request, ?int $default = null): int
    {
        $year = $request->query('year');

        return is_string($year) && preg_match('/^20\d\d$/', $year) === 1
            ? (int) $year
            : $default ?? PayPeriods::today()->year;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function yearOptions(Company $company, int $chosen): array
    {
        $current = PayPeriods::today()->year;
        $years = $company->leaveBalances()->distinct()->pluck('year')
            ->push($current + 1, $current, $current - 1, $chosen)->unique()->sortDesc();

        return array_values($years->map(fn (int $year) => ['value' => (string) $year, 'label' => (string) $year])->all());
    }
}
