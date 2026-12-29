<?php

namespace App\Support\Payroll;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\Company;
use App\Models\PayrollItem;
use App\Models\PayrollLoan;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Read-only access to approved and paid payrolls, for reports. Drafts and
 * reopened payrolls are never included.
 *
 * Contributions belong to the month in which the cut-off ends
 * (contribution_month). Pay and withholding tax go by payday.
 */
final class ApprovedPayroll
{
    /**
     * @return HasMany<PayrollRun, Company>
     */
    public static function runs(Company $company): HasMany
    {
        return $company->hasMany(PayrollRun::class)->whereIn('status', PayrollStatus::locked());
    }

    /**
     * Get one row per employee per payroll, by payday. Lines and the run are
     * loaded. Names, department and rates are those at the time of the run.
     *
     * @return HasMany<PayrollItem, Company>
     */
    public static function items(Company $company, ?string $from = null, ?string $to = null): HasMany
    {
        return $company->hasMany(PayrollItem::class)
            ->whereHas('run', fn (Builder $run) => $run
                ->whereIn('status', PayrollStatus::locked())
                ->when($from !== null, fn (Builder $query) => $query->where('payday', '>=', $from))
                ->when($to !== null, fn (Builder $query) => $query->where('payday', '<=', $to)))
            ->with(['run', 'lines']);
    }

    /**
     * Get the contributions of a month for each employee, added up over its
     * payrolls, by name. SSS leaves out MPF and EC, which have their own
     * amounts. The keys of the amounts are those in PayResult::CONTRIBUTIONS.
     *
     * @param  string  $month  YYYY-MM
     * @return list<array{employee_id: int|null, employee_number: string, name: string, department: string|null, gross: numeric-string, amounts: array<string, numeric-string>}>
     */
    public static function contributions(Company $company, string $month): array
    {
        $rows = [];
        $items = $company->hasMany(PayrollItem::class)
            ->whereHas('run', fn (Builder $run) => $run
                ->whereIn('status', PayrollStatus::locked())
                ->where('type', PayrollRunType::Regular)
                ->where('contribution_month', $month))
            ->orderBy('list_name')->orderBy('id')->get();

        foreach ($items as $item) {
            $key = $item->employee_id ?? "item-{$item->id}";
            $amounts = $rows[$key]['amounts'] ?? [];

            foreach (PayResult::CONTRIBUTIONS as $column) {
                /** @var numeric-string $amount */
                $amount = $item->getAttribute($column);
                $amounts[$column] = bcadd($amounts[$column] ?? '0', $amount, 2);
            }

            $rows[$key] = [
                'employee_id' => $item->employee_id,
                'employee_number' => $item->employee_number,
                'name' => $item->list_name,
                'department' => $item->department,
                'gross' => bcadd($rows[$key]['gross'] ?? '0', $item->gross, 2),
                'amounts' => $amounts,
            ];
        }

        return array_values($rows);
    }

    /**
     * Get the loans with their balances today.
     *
     * @return HasMany<PayrollLoan, Company>
     */
    public static function loans(Company $company): HasMany
    {
        return $company->hasMany(PayrollLoan::class)->with('employee');
    }
}
