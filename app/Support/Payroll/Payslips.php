<?php

namespace App\Support\Payroll;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryType;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payslips as people see them. They come from the figures saved with the
 * payroll, never from the current employee record.
 */
final class Payslips
{
    /**
     * Get an employee's own payslips, newest payday first. Only approved and
     * paid payrolls have payslips. Find one with findOrFail on this query, so
     * that somebody else's payslip is not found.
     *
     * @return Builder<PayrollItem>
     */
    public static function forEmployee(Employee $employee): Builder
    {
        return PayrollItem::query()
            ->where('company_id', $employee->company_id)
            ->where('employee_id', $employee->id)
            ->whereHas('run', fn (Builder $run) => $run
                ->where('company_id', $employee->company_id)
                ->whereIn('status', PayrollStatus::locked()))
            ->with('run')
            ->orderByDesc(PayrollRun::query()->select('payday')->whereColumn('payroll_runs.id', 'payroll_items.payroll_run_id'))
            ->orderByDesc('id');
    }

    /**
     * Get everything a payslip shows. Government and bank numbers have only
     * their last four digits.
     *
     * @return array<string, mixed>
     */
    public static function present(PayrollItem $item): array
    {
        $run = $item->run;
        $sections = ['earning' => [], 'deduction' => [], 'contribution' => []];

        foreach ($item->lines as $line) {
            $sections[$line->section][] = $line->only(['id', 'code', 'label', 'detail', 'amount']);
        }

        $taken = Money::sum($item->lines->filter(fn (PayrollLine $line) => $line->section === 'deduction')
            ->map(fn (PayrollLine $line) => $line->amount));
        $company = $run->company_snapshot ?? [];
        $is13th = $run->type === PayrollRunType::ThirteenthMonth;

        return [
            'id' => $item->id,
            'title' => $is13th ? '13th month payslip' : 'Payslip',
            'is_thirteenth_month' => $is13th,
            'status' => $run->status->value,
            'status_label' => $run->status->label(),
            'company' => [
                'name' => $company['name'] ?? '',
                'trade_name' => $company['trade_name'] ?? null,
                'address' => $company['address'] ?? '',
            ],
            'period' => ['start' => $run->period_start, 'end' => $run->period_end],
            'payday' => $run->payday,
            'employee' => [
                'name' => $item->employee_name,
                'number' => $item->employee_number,
                'department' => $item->department,
                'position' => $item->position,
                'salary_type' => $item->salary_type->value,
                'rate' => match ($item->salary_type) {
                    SalaryType::Monthly => $item->monthly_rate,
                    SalaryType::Daily => $item->daily_rate,
                    SalaryType::Hourly => $item->hourly_rate,
                },
                'numbers' => $item->masked_numbers ?? [],
            ],
            'earnings' => $sections['earning'],
            'deductions' => $sections['deduction'],
            'contributions' => $sections['contribution'],
            'employer' => [
                'sss' => bcadd($item->sss_employer, $item->sss_ec, 2),
                'mpf' => $item->mpf_employer,
                'philhealth' => $item->philhealth_employer,
                'pagibig' => $item->pagibig_employer,
            ],
            'totals' => [
                'gross' => $item->gross,
                'deductions' => $taken,
                'contributions' => Money::minus($item->deductions, $taken),
                'taxable' => $item->taxable,
                'net' => $item->net,
            ],
            'year' => substr($run->payday, 0, 4),
            // Null until the payroll is approved.
            'year_to_date' => $item->year_to_date,
        ];
    }
}
