<?php

namespace App\Support\Payroll;

use App\Enums\PayrollRunType;
use App\Models\Company;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The approved payrolls paid this year, for the dashboard. Where there are
 * none, the dashboard shows estimates.
 */
final readonly class DashboardPayroll
{
    /**
     * @param  Collection<int, PayrollRun>  $runs  Oldest payday first
     */
    private function __construct(private Collection $runs, private string $month) {}

    public static function for(?Company $company, CarbonImmutable $today): self
    {
        // The dashboard also works before the payroll tables are migrated.
        $runs = $company === null || ! Schema::hasTable('payroll_loan_entries') ? new Collection : ApprovedPayroll::runs($company)
            ->whereBetween('payday', [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()])
            ->orderBy('payday')->orderBy('id')
            ->get(['id', 'company_id', 'type', 'period_start', 'period_end', 'payday', 'gross', 'deductions', 'net'])->toBase();

        return new self($runs, $today->format('Y-m'));
    }

    /**
     * Get the gross pay of each month of the year. Null without an approved
     * payroll.
     *
     * @return list<numeric-string|null>
     */
    public function months(): array
    {
        $year = substr($this->month, 0, 4);

        return array_map(function (int $month) use ($year): ?string {
            $runs = $this->paidIn(sprintf('%s-%02d', $year, $month));

            return $runs->isEmpty() ? null : Money::sum($runs->map(fn (PayrollRun $run) => $run->gross));
        }, range(1, 12));
    }

    /**
     * Get the totals of the payrolls paid this month.
     *
     * @return array{runs: int, gross: numeric-string, deductions: numeric-string, net: numeric-string}|null
     */
    public function thisMonth(): ?array
    {
        $runs = $this->paidIn($this->month);

        return $runs->isEmpty() ? null : [
            'runs' => $runs->count(),
            'gross' => Money::sum($runs->map(fn (PayrollRun $run) => $run->gross)),
            'deductions' => Money::sum($runs->map(fn (PayrollRun $run) => $run->deductions)),
            'net' => Money::sum($runs->map(fn (PayrollRun $run) => $run->net)),
        ];
    }

    /**
     * @return numeric-string|null
     */
    public function netFor(string $start, string $end): ?string
    {
        return $this->regular()->first(fn (PayrollRun $run) => $run->period_start === $start && $run->period_end === $end)?->net;
    }

    /**
     * Get what the latest payroll paid to these employees.
     *
     * @param  list<int>  $employeeIds
     * @return list<array<string, mixed>>
     */
    public function latestPayslips(array $employeeIds): array
    {
        $run = $this->regular()->last();

        if ($run === null || $employeeIds === []) {
            return [];
        }

        return array_values($run->items()->whereIn('employee_id', $employeeIds)->get()->map(function (PayrollItem $item) use ($run): array {
            $sss = bcadd($item->sss_employee, $item->mpf_employee, 2);

            return [
                'id' => $item->id,
                'employeeId' => $item->employee_id,
                'runId' => $run->id,
                'start' => $run->period_start,
                'end' => $run->period_end,
                'gross' => $item->gross,
                'sss' => $sss,
                'philHealth' => $item->philhealth_employee,
                'pagIbig' => $item->pagibig_employee,
                'withholdingTax' => $item->withholding_tax,
                'other' => Money::minus($item->deductions, Money::sum([
                    $sss, $item->philhealth_employee, $item->pagibig_employee, $item->withholding_tax,
                ])),
                'net' => $item->net,
            ];
        })->all());
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    private function regular(): Collection
    {
        return $this->runs->filter(fn (PayrollRun $run) => $run->type === PayrollRunType::Regular);
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    private function paidIn(string $month): Collection
    {
        return $this->runs->filter(fn (PayrollRun $run) => str_starts_with($run->payday, $month));
    }
}
