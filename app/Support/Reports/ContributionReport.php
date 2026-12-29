<?php

namespace App\Support\Reports;

use App\Models\Company;
use App\Models\Employee;
use App\Support\Payroll\ApprovedPayroll;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ContributionReport implements Report
{
    use ReadsPayroll;

    /**
     * The number each view shows, by employee field.
     */
    public const array NUMBERS = ['sss' => 'sss_number', 'philhealth' => 'philhealth_number', 'pagibig' => 'pagibig_number', 'tax' => 'tin'];

    /**
     * Amounts of each fund as employee and employer shares. Employees'
     * Compensation (EC) is paid by the employer only.
     */
    private const array FUNDS = [
        'SSS' => ['sss', ['sss_employee'], ['sss_employer', 'sss_ec']],
        'SSS provident fund (MPF)' => ['sss', ['mpf_employee'], ['mpf_employer']],
        'PhilHealth' => ['philhealth', ['philhealth_employee'], ['philhealth_employer']],
        'Pag-IBIG' => ['pagibig', ['pagibig_employee'], ['pagibig_employer']],
    ];

    private const string WORKING_LIST = 'From approved payrolls only. This is a working list, not an official form or upload file.';

    public function title(): string
    {
        return 'Government Contributions';
    }

    public function views(): array
    {
        return [
            new ReportView('summary', 'Summary', 'month', []),
            new ReportView('sss', 'SSS', 'month', ['search', 'department']),
            new ReportView('philhealth', 'PhilHealth', 'month', ['search', 'department']),
            new ReportView('pagibig', 'Pag-IBIG', 'month', ['search', 'department']),
            new ReportView('tax', 'Withholding tax', 'month', ['search', 'department']),
        ];
    }

    public function table(ReportQuery $query): ReportTable
    {
        return match ($query->view) {
            'sss' => $this->shares($query, 'sss_number', 'SSS number', [
                'sss_employee' => 'SSS, employee', 'sss_employer' => 'SSS, employer', 'sss_ec' => 'EC, employer',
                'mpf_employee' => 'MPF, employee', 'mpf_employer' => 'MPF, employer',
            ]),
            'philhealth' => $this->shares($query, 'philhealth_number', 'PhilHealth number', ['philhealth_employee' => 'Employee share', 'philhealth_employer' => 'Employer share']),
            'pagibig' => $this->shares($query, 'pagibig_number', 'Pag-IBIG number', ['pagibig_employee' => 'Employee share', 'pagibig_employer' => 'Employer share']),
            'tax' => $this->tax($query),
            default => $this->summary($query),
        };
    }

    /**
     * Get the newest month (YYYY-MM) with an approved payroll.
     */
    public static function latestMonth(Company $company): ?string
    {
        $month = self::hasPayroll() ? ApprovedPayroll::runs($company)->max('contribution_month') : null;

        return is_string($month) ? $month : null;
    }

    private function summary(ReportQuery $query): ReportTable
    {
        $people = $this->contributions($query);
        $taxed = $this->taxed($query);
        $employees = $this->people($query->company, [...array_column($people, 'employee_id'), ...array_column($taxed, 'employee_id')]);
        $missing = fn (array $ids, string $field): int => count(array_filter(
            $ids, fn (?int $id) => ($id === null ? null : $employees->get($id))?->getAttribute($field) === null,
        ));
        $rows = [];

        if ($people !== [] || $taxed !== []) {
            foreach (self::FUNDS as $name => [$view, $employeeShares, $employerShares]) {
                [$employee, $employer] = [0, 0];

                foreach ($people as $person) {
                    $employee += array_sum(array_intersect_key($person['amounts'], array_flip($employeeShares)));
                    $employer += array_sum(array_intersect_key($person['amounts'], array_flip($employerShares)));
                }

                $rows[] = [
                    'id' => count($rows) + 1, 'name' => $name, 'people' => count($people),
                    'missing' => $missing(array_column($people, 'employee_id'), self::NUMBERS[$view]),
                    'employee' => $employee, 'employer' => $employer, 'total' => $employee + $employer,
                ];
            }

            $tax = array_sum(array_column($taxed, 'tax'));
            $rows[] = [
                'id' => count($rows) + 1, 'name' => 'Withholding tax', 'people' => count($taxed),
                'missing' => $missing(array_column($taxed, 'employee_id'), 'tin'),
                'employee' => $tax, 'employer' => 0, 'total' => $tax,
            ];
        }

        return $this->result($query, $rows, [
            new ReportColumn('name', 'Contribution', width: 1.8),
            new ReportColumn('people', 'Employees', 'count'),
            new ReportColumn('missing', 'Without a number', 'count'),
            new ReportColumn('employee', 'Employee share', 'money', total: true),
            new ReportColumn('employer', 'Employer share', 'money', total: true),
            new ReportColumn('total', 'Total', 'money', total: true),
        ], 'Contributions belong to the month the cut-off ends in, withholding tax to the month of the payday. SSS includes EC. '.self::WORKING_LIST);
    }

    /**
     * @param  'sss_number'|'philhealth_number'|'pagibig_number'  $field
     * @param  array<string, string>  $amounts  Column labels
     */
    private function shares(ReportQuery $query, string $field, string $label, array $amounts): ReportTable
    {
        $rows = [];

        foreach ($this->contributions($query) as $person) {
            $shares = array_intersect_key($person['amounts'], $amounts);
            $rows[] = [
                'employee_id' => $person['employee_id'], 'name' => $person['name'], 'employee_number' => $person['employee_number'],
                'amounts' => [...$shares, 'total' => array_sum($shares)],
            ];
        }

        return $this->result($query, $this->listed($query, $rows, $field), [
            ...$this->personColumns($field, $label),
            ...array_map(fn (string $key) => new ReportColumn($key, $amounts[$key], 'money', total: true), array_keys($amounts)),
            new ReportColumn('total', 'Total', 'money', total: true),
        ], 'For cut-offs that end in this month. '.self::WORKING_LIST);
    }

    private function tax(ReportQuery $query): ReportTable
    {
        $rows = array_map(fn (array $row) => [
            'employee_id' => $row['employee_id'], 'name' => $row['name'], 'employee_number' => $row['employee_number'],
            'amounts' => ['gross' => $row['gross'], 'taxable' => $row['taxable'], 'tax' => $row['tax']],
        ], $this->taxed($query));

        return $this->result($query, $this->listed($query, $rows, 'tin'), [
            ...$this->personColumns('tin', 'TIN'),
            new ReportColumn('gross', 'Gross pay', 'money', total: true),
            new ReportColumn('taxable', 'Taxable pay', 'money', total: true),
            new ReportColumn('tax', 'Tax withheld', 'money', total: true),
        ], 'For paydays in this month. '.self::WORKING_LIST);
    }

    /**
     * @return list<ReportColumn>
     */
    private function personColumns(string $field, string $label): array
    {
        return [
            new ReportColumn('name', 'Name', width: 1.8),
            new ReportColumn('employee_number', 'Employee ID'),
            new ReportColumn($field, $label, 'private', width: 1.4),
        ];
    }

    /**
     * @return list<array{employee_id: int|null, name: string, employee_number: string, amounts: array<string, int>}>
     */
    private function contributions(ReportQuery $query): array
    {
        return array_map(fn (array $row) => [
            'employee_id' => $row['employee_id'],
            'name' => $row['name'],
            'employee_number' => $row['employee_number'],
            'amounts' => array_map(fn (string $amount) => self::centavos($amount), $row['amounts']),
        ], self::hasPayroll() ? ApprovedPayroll::contributions($query->company, substr($query->start, 0, 7)) : []);
    }

    /**
     * Get the tax withheld on the paydays of the month, by employee.
     *
     * @return list<array{employee_id: int|null, name: string, employee_number: string, gross: int, taxable: int, tax: int}>
     */
    private function taxed(ReportQuery $query): array
    {
        $runs = PayrollReport::approvedRuns($query->company, $query->start, $query->end)->pluck('id');

        if ($runs->isEmpty()) {
            return [];
        }

        $rows = [];
        $items = DB::table('payroll_items')
            ->where('company_id', $query->company->id)
            ->whereIn('payroll_run_id', $runs)
            ->orderBy('list_name')->orderBy('id')
            ->get(['employee_id', 'employee_number', 'list_name', 'gross', 'taxable', 'withholding_tax']);

        foreach ($items as $item) {
            $key = $item->employee_id ?? "{$item->list_name}|{$item->employee_number}";
            $rows[$key] = [
                'employee_id' => $item->employee_id === null ? null : (int) $item->employee_id,
                'name' => (string) $item->list_name,
                'employee_number' => (string) $item->employee_number,
                'gross' => ($rows[$key]['gross'] ?? 0) + self::centavos($item->gross),
                'taxable' => ($rows[$key]['taxable'] ?? 0) + self::centavos($item->taxable),
                'tax' => ($rows[$key]['tax'] ?? 0) + self::centavos($item->withholding_tax),
            ];
        }

        return array_values($rows);
    }

    /**
     * Apply the filters and add the government number. The department is the
     * one the employee is in today, like the number.
     *
     * @param  list<array{employee_id: int|null, name: string, employee_number: string, amounts: array<string, int>}>  $rows
     * @return list<array<string, string|int|null>>
     */
    private function listed(ReportQuery $query, array $rows, string $field): array
    {
        $employees = $this->people($query->company, array_column($rows, 'employee_id'));
        $listed = [];

        foreach ($rows as $index => $row) {
            $employee = $row['employee_id'] === null ? null : $employees->get($row['employee_id']);

            if (($query->department !== null && $employee?->department_id !== $query->department)
                || ! self::matches($query->search, $row['name'], $row['employee_number'])) {
                continue;
            }

            $number = $employee?->getAttribute($field);
            $listed[] = [
                // The page asks for full numbers by employee, so that is the id.
                'id' => $employee->id ?? -$index - 1,
                'name' => $row['name'],
                'employee_number' => $row['employee_number'],
                $field => is_string($number) ? $number : null,
                ...$row['amounts'],
            ];
        }

        return $listed;
    }

    /**
     * @param  array<int, int|null>  $ids
     * @return Collection<int, Employee>
     */
    private function people(Company $company, array $ids): Collection
    {
        return $company->employees()->withTrashed()->whereIn('id', array_unique(array_filter($ids)))
            ->get(['id', 'department_id', ...array_values(self::NUMBERS)])->keyBy('id')->toBase();
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $rows
     * @param  list<ReportColumn>  $columns
     */
    private function result(ReportQuery $query, array $rows, array $columns, string $note): ReportTable
    {
        return new ReportTable($columns, $rows, $note, self::latestMonth($query->company) !== null);
    }
}
