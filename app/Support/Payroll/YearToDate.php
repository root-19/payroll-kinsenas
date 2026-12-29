<?php

namespace App\Support\Payroll;

use App\Models\Company;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds up what approved payrolls have already paid and taken.
 */
final class YearToDate
{
    /**
     * Columns shown as year to date on the payslip.
     */
    public const array COLUMNS = [
        'gross', 'benefits', 'taxable', 'withholding_tax', 'sss_employee', 'mpf_employee', 'philhealth_employee',
        'pagibig_employee', 'deductions', 'net', 'basic_earned',
    ];

    /**
     * Get the totals of each employee from payrolls paid in a year.
     *
     * @return array<int, array<string, numeric-string>> By employee ID
     */
    public static function paidIn(Company $company, int $year, ?PayrollRun $except = null): array
    {
        return self::totals(self::items($company, $except, fn (Builder $run) => $run
            ->whereBetween('payday', ["{$year}-01-01", "{$year}-12-31"])), self::COLUMNS);
    }

    /**
     * Get the contributions already taken for a month.
     *
     * @return array<int, array<string, numeric-string>> By employee ID
     */
    public static function contributionsOf(Company $company, string $month, ?PayrollRun $except = null): array
    {
        return self::totals(
            self::items($company, $except, fn (Builder $run) => $run->where('contribution_month', $month)),
            PayResult::CONTRIBUTIONS,
        );
    }

    /**
     * Get the basic pay earned in cut-offs that end in a year.
     *
     * @return array<int, array<string, numeric-string>> By employee ID
     */
    public static function basicEarnedIn(Company $company, int $year): array
    {
        return self::totals(self::items($company, null, fn (Builder $run) => $run
            ->where('type', 'regular')
            ->whereBetween('period_end', ["{$year}-01-01", "{$year}-12-31"])), ['basic_earned']);
    }

    /**
     * @param  callable(Builder<PayrollRun>): mixed  $filter
     * @return Builder<PayrollItem>
     */
    private static function items(Company $company, ?PayrollRun $except, callable $filter): Builder
    {
        return PayrollItem::query()
            ->where('company_id', $company->id)
            ->whereNotNull('employee_id')
            ->whereHas('run', function (Builder $run) use ($except, $filter): void {
                /** @var Builder<PayrollRun> $run */
                $run->locked()->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id));
                $filter($run);
            });
    }

    /**
     * @param  Builder<PayrollItem>  $items
     * @param  list<string>  $columns
     * @return array<int, array<string, numeric-string>>
     */
    private static function totals(Builder $items, array $columns): array
    {
        $totals = [];

        // Added up here and not by the database, which may use floats.
        foreach ($items->get(['id', 'employee_id', ...$columns]) as $item) {
            foreach ($columns as $column) {
                /** @var numeric-string $amount */
                $amount = $item->getAttribute($column);
                $totals[(int) $item->employee_id][$column] = bcadd($totals[(int) $item->employee_id][$column] ?? '0', $amount, 2);
            }
        }

        return $totals;
    }
}
