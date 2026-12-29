<?php

namespace App\Support\Reports;

use App\Enums\PayrollRunType;
use App\Models\Company;
use App\Models\PayrollRun;
use App\Support\Payroll\ApprovedPayroll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PayrollReport implements Report
{
    use ReadsPayroll;

    private const array BASIC = ['basic', 'regular', 'paid_leave'];

    private const array PREMIUMS = ['overtime', 'holiday', 'rest_day', 'night_differential'];

    private const array UNWORKED = ['absence', 'late', 'undertime'];

    private const array AMOUNTS = [
        'basic', 'premiums', 'other_earnings', 'gross', 'unworked', 'contributions', 'tax', 'other_deductions', 'net', 'employer', 'cost',
    ];

    public function title(): string
    {
        return 'Payroll';
    }

    public function views(): array
    {
        return [
            new ReportView('employees', 'By employee', 'range', ['search', 'department', 'run']),
            new ReportView('departments', 'By department', 'range', ['department', 'run']),
            new ReportView('runs', 'By payroll', 'range', []),
            new ReportView('loans', 'Loan balances', 'none', ['search', 'department']),
        ];
    }

    public function table(ReportQuery $query): ReportTable
    {
        return match ($query->view) {
            'departments' => $this->departments($query),
            'runs' => $this->runs($query),
            'loans' => $this->loans($query),
            default => $this->employees($query),
        };
    }

    /**
     * Get the approved payrolls paid in a period, newest first.
     *
     * @return Collection<int, PayrollRun>
     */
    public static function approvedRuns(Company $company, ?string $from = null, ?string $to = null): Collection
    {
        if (! self::hasPayroll()) {
            return new Collection;
        }

        return ApprovedPayroll::runs($company)
            ->when($from !== null, fn ($runs) => $runs->where('payday', '>=', $from))
            ->when($to !== null, fn ($runs) => $runs->where('payday', '<=', $to))
            ->orderByDesc('payday')->orderByDesc('id')->get()->toBase();
    }

    public static function runName(PayrollRun $run): string
    {
        $start = CarbonImmutable::parse($run->period_start);
        $end = CarbonImmutable::parse($run->period_end);
        $name = $start->format($start->isSameMonth($end) ? 'j' : ($start->isSameYear($end) ? 'j M' : 'j M Y')).' to '.$end->format('j M Y');

        return $run->type === PayrollRunType::Regular ? $name : "{$run->type->label()}, {$name}";
    }

    private function employees(ReportQuery $query): ReportTable
    {
        $rows = [];

        foreach ($this->items($query) as $item) {
            if (! self::matches($query->search, $item['name'], $item['employee_number'])) {
                continue;
            }

            $key = $item['employee_id'] ?? "{$item['name']}|{$item['employee_number']}";
            // Items come oldest first, so the latest name and department stay.
            $rows[$key] = [...self::add($rows[$key] ?? [], $item), 'name' => $item['name'], 'employee_number' => $item['employee_number'], 'department' => $item['department']];
        }

        return $this->result($query, self::byName($rows, 'name'), [
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID', width: 0.9),
            new ReportColumn('department', 'Department', width: 1.1),
        ]);
    }

    private function departments(ReportQuery $query): ReportTable
    {
        $rows = [];
        $people = [];

        foreach ($this->items($query) as $item) {
            $department = $item['department'] ?? 'No department';
            $people[$department][$item['employee_id'] ?? "{$item['name']}|{$item['employee_number']}"] = true;
            $rows[$department] = [...self::add($rows[$department] ?? [], $item), 'department' => $department, 'people' => count($people[$department])];
        }

        return $this->result($query, self::byName($rows, 'department'), [
            new ReportColumn('department', 'Department', width: 1.8),
            // Without a total: someone who moved counts in both departments.
            new ReportColumn('people', 'Employees', 'count', width: 0.8),
        ]);
    }

    private function runs(ReportQuery $query): ReportTable
    {
        $rows = [];
        $people = [];
        $runs = self::approvedRuns($query->company, $query->start, $query->end)->keyBy('id');

        foreach ($this->items($query) as $item) {
            $run = $runs[$item['run_id']];
            $people[$run->id] = ($people[$run->id] ?? 0) + 1;
            $rows[$run->id] = [
                ...self::add($rows[$run->id] ?? [], $item),
                'payroll' => self::runName($run), 'payday' => $run->payday,
                'people' => $people[$run->id],
            ];
        }

        return $this->result($query, array_values($rows), [
            new ReportColumn('payroll', 'Payroll', width: 1.9),
            new ReportColumn('payday', 'Payday', 'date', width: 0.9),
            new ReportColumn('people', 'Employees', 'count', width: 0.8),
        ]);
    }

    private function loans(ReportQuery $query): ReportTable
    {
        $rows = [];

        foreach (self::hasPayroll() ? ApprovedPayroll::loans($query->company)->with('employee.department:id,name')->get() : [] as $loan) {
            $employee = $loan->employee;

            if (($query->department !== null && $employee->department_id !== $query->department)
                || ! self::matches($query->search, $employee->listName(), $employee->employee_number)) {
                continue;
            }

            $rows[] = [
                'id' => $loan->id,
                'name' => $employee->listName(),
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
                'loan' => $loan->name(),
                'starts_on' => $loan->starts_on,
                'amount' => self::centavos($loan->amount),
                'collected' => self::centavos($loan->amount) - self::centavos($loan->balance),
                'balance' => self::centavos($loan->balance),
                'amortization' => self::centavos($loan->amortization),
                'state' => ucfirst($loan->state()),
            ];
        }

        usort($rows, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return new ReportTable([
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID', width: 0.9),
            new ReportColumn('department', 'Department', width: 1.2),
            new ReportColumn('loan', 'Loan', width: 1.3),
            new ReportColumn('starts_on', 'First deduction', 'date'),
            new ReportColumn('amount', 'Amount', 'money', total: true),
            new ReportColumn('collected', 'Collected', 'money', total: true),
            new ReportColumn('balance', 'Balance', 'money', total: true),
            new ReportColumn('amortization', 'Per payroll', 'money'),
            new ReportColumn('state', 'Status', width: 0.7),
        ], $rows, 'Balances as of today, after the deductions in approved payrolls.', self::hasPayroll() && ApprovedPayroll::loans($query->company)->exists());
    }

    /**
     * Get the amounts of every employee in every payroll, oldest payday
     * first. The parts always add up to the gross and net of the payroll.
     *
     * @return iterable<array{run_id: int, employee_id: int|null, name: string, employee_number: string, department: string|null, basic: int, premiums: int, other_earnings: int, gross: int, unworked: int, contributions: int, tax: int, other_deductions: int, net: int, employer: int, cost: int}>
     */
    private function items(ReportQuery $query): iterable
    {
        $runs = self::approvedRuns($query->company, $query->start, $query->end)
            ->when($query->run, fn (Collection $runs, int $id) => $runs->where('id', $id))
            ->reverse();

        foreach ($runs as $run) {
            // One payroll at a time, as plain rows: a year of them would not
            // fit in memory as models.
            $parts = [];
            $lines = DB::table('payroll_lines')
                ->join('payroll_items', 'payroll_items.id', '=', 'payroll_lines.payroll_item_id')
                ->where('payroll_items.payroll_run_id', $run->id)
                ->whereIn('payroll_lines.code', [...self::BASIC, ...self::PREMIUMS, ...self::UNWORKED])
                ->get(['payroll_lines.payroll_item_id', 'payroll_lines.code', 'payroll_lines.amount']);

            foreach ($lines as $line) {
                $part = match (true) {
                    in_array($line->code, self::BASIC, true) => 'basic',
                    in_array($line->code, self::PREMIUMS, true) => 'premiums',
                    default => 'unworked',
                };
                $parts[$line->payroll_item_id][$part] = ($parts[$line->payroll_item_id][$part] ?? 0) + self::centavos($line->amount);
            }

            $items = DB::table('payroll_items')
                ->where('company_id', $query->company->id)
                ->where('payroll_run_id', $run->id)
                ->when($query->department, fn ($items, int $id) => $items->where('department_id', $id))
                ->orderBy('id')
                ->get([
                    'id', 'employee_id', 'employee_number', 'list_name', 'department', 'gross', 'deductions', 'net', 'withholding_tax',
                    'sss_employee', 'mpf_employee', 'philhealth_employee', 'pagibig_employee',
                    'sss_employer', 'sss_ec', 'mpf_employer', 'philhealth_employer', 'pagibig_employer',
                ]);

            foreach ($items as $item) {
                $basic = $parts[$item->id]['basic'] ?? 0;
                $premiums = $parts[$item->id]['premiums'] ?? 0;
                $unworked = $parts[$item->id]['unworked'] ?? 0;
                $gross = self::centavos($item->gross);
                $tax = self::centavos($item->withholding_tax);
                $contributions = self::centavos($item->sss_employee) + self::centavos($item->mpf_employee)
                    + self::centavos($item->philhealth_employee) + self::centavos($item->pagibig_employee);
                $employer = self::centavos($item->sss_employer) + self::centavos($item->sss_ec) + self::centavos($item->mpf_employer)
                    + self::centavos($item->philhealth_employer) + self::centavos($item->pagibig_employer);

                yield [
                    'run_id' => $run->id,
                    'employee_id' => $item->employee_id === null ? null : (int) $item->employee_id,
                    'name' => (string) $item->list_name,
                    'employee_number' => (string) $item->employee_number,
                    'department' => $item->department === null ? null : (string) $item->department,
                    'basic' => $basic,
                    'premiums' => $premiums,
                    'other_earnings' => $gross - $basic - $premiums,
                    'gross' => $gross,
                    'unworked' => $unworked,
                    'contributions' => $contributions,
                    'tax' => $tax,
                    'other_deductions' => self::centavos($item->deductions) - $unworked - $contributions - $tax,
                    'net' => self::centavos($item->net),
                    'employer' => $employer,
                    'cost' => $gross - $unworked + $employer,
                ];
            }
        }
    }

    /**
     * @param  array<string, string|int|null>  $sum
     * @param  array<string, string|int|null>  $item
     * @return array<string, int>
     */
    private static function add(array $sum, array $item): array
    {
        $added = [];

        foreach (self::AMOUNTS as $key) {
            $added[$key] = (int) ($sum[$key] ?? 0) + (int) ($item[$key] ?? 0);
        }

        return $added;
    }

    /**
     * @param  array<int|string, array<string, string|int|null>>  $rows
     * @return list<array<string, string|int|null>>
     */
    private static function byName(array $rows, string $key): array
    {
        usort($rows, fn (array $a, array $b) => strnatcasecmp((string) $a[$key], (string) $b[$key]));

        return $rows;
    }

    /**
     * @param  list<array<string, string|int|null>>  $rows
     * @param  list<ReportColumn>  $columns
     */
    private function result(ReportQuery $query, array $rows, array $columns): ReportTable
    {
        return new ReportTable([
            ...$columns,
            new ReportColumn('basic', 'Basic pay', 'money', total: true),
            new ReportColumn('premiums', 'Premiums', 'money', total: true),
            new ReportColumn('other_earnings', 'Other pay', 'money', total: true),
            new ReportColumn('gross', 'Gross pay', 'money', total: true),
            new ReportColumn('unworked', 'Absent, late', 'money', total: true),
            new ReportColumn('contributions', 'Contributions', 'money', total: true, width: 1.2),
            new ReportColumn('tax', 'Tax', 'money', total: true),
            new ReportColumn('other_deductions', 'Loans, other', 'money', total: true),
            new ReportColumn('net', 'Net pay', 'money', total: true),
            new ReportColumn('employer', 'Employer share', 'money', total: true),
            new ReportColumn('cost', 'Employer cost', 'money', total: true),
        ], array_map(fn (array $row, int $index) => ['id' => $index + 1, ...$row], $rows, array_keys($rows)),
            'Approved payrolls only, by payday. Premiums are overtime, holiday, rest day and night pay. Employer cost is gross pay less absences and lates, plus the employer share of contributions.',
            self::approvedRuns($query->company)->isNotEmpty());
    }
}
