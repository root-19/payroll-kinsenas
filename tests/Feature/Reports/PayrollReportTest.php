<?php

namespace Tests\Feature\Reports;

use App\Models\Company;
use App\Models\Employee;
use App\Support\Reports\ContributionReport;
use App\Support\Reports\PayrollReport;
use App\Support\Reports\ReportQuery;
use App\Support\Reports\ReportTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Employees\EmployeeTestCase;

class PayrollReportTest extends EmployeeTestCase
{
    private const array LINES = [
        ['earning', 'basic', 1000000], ['earning', 'overtime', 50010], ['earning', 'allowance', 100000],
        ['deduction', 'absence', 40005], ['deduction', 'late', 1001], ['deduction', 'cash_advance', 50000],
    ];

    private Employee $ana;

    private Employee $ben;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-18 10:00:00');
        [$finance] = $this->job();
        $this->ana = $this->employee([
            'employee_number' => 'E-1', 'last_name' => 'Peña', 'department_id' => $finance->id,
            'sss_number' => '3412345678', 'philhealth_number' => '123456789012', 'pagibig_number' => '123412341234', 'tin' => '123456789',
        ]);
        $this->ben = $this->employee(['employee_number' => 'E-2', 'last_name' => 'Cruz', 'department_id' => null, 'sss_number' => null, 'tin' => null]);

        // Its cut-off ends in November, its payday is in December.
        $this->approve($this->company, [$this->ana, $this->ben], '2026-11-16', '2026-11-30', '2026-12-05');
        $this->approve($this->company, [$this->ana, $this->ben], '2026-12-01', '2026-12-15', '2026-12-20', 'paid');
        $this->approve($this->company, [$this->ana], '2026-12-16', '2026-12-31', '2027-01-05', 'draft');
        $this->approve($this->otherCompany, [Employee::factory()->create(['company_id' => $this->otherCompany->id])], '2026-12-01', '2026-12-15', '2026-12-20');
    }

    /**
     * Save a payroll with the same known amounts for everyone.
     *
     * @param  list<Employee>  $employees
     */
    private function approve(Company $company, array $employees, string $start, string $end, string $payday, string $status = 'approved'): int
    {
        $count = count($employees);
        $run = DB::table('payroll_runs')->insertGetId([
            'company_id' => $company->id, 'type' => 'regular', 'frequency' => 'semi_monthly', 'period_start' => $start, 'period_end' => $end,
            'payday' => $payday, 'contribution_month' => substr($end, 0, 7), 'contribution_timing' => 'split', 'status' => $status, 'headcount' => $count,
            'gross' => 11500.10 * $count, 'deductions' => 2160.31 * $count, 'net' => 9339.79 * $count, 'employer_contributions' => 1735.25 * $count,
        ]);

        foreach ($employees as $employee) {
            $item = DB::table('payroll_items')->insertGetId([
                'company_id' => $company->id, 'payroll_run_id' => $run, 'employee_id' => $employee->id, 'employee_number' => $employee->employee_number,
                'employee_name' => $employee->fullName(), 'list_name' => $employee->listName(), 'department_id' => $employee->department_id,
                'department' => $employee->department?->name, 'salary_type' => 'monthly', 'monthly_rate' => 20000, 'daily_rate' => 900, 'hourly_rate' => 112.5,
                'work_days_per_year' => 261, 'gross' => 11500.10, 'taxable' => 9000, 'deductions' => 2160.31, 'net' => 9339.79, 'withholding_tax' => 200.25,
                'sss_employee' => 500, 'sss_employer' => 1000, 'sss_ec' => 10, 'mpf_employee' => 25, 'mpf_employer' => 50,
                'philhealth_employee' => 250.25, 'philhealth_employer' => 250.25, 'pagibig_employee' => 275, 'pagibig_employer' => 425,
            ]);

            foreach (self::LINES as [$section, $code, $centavos]) {
                DB::table('payroll_lines')->insert([
                    'company_id' => $company->id, 'payroll_item_id' => $item, 'section' => $section, 'code' => $code, 'label' => $code, 'amount' => $centavos / 100,
                ]);
            }
        }

        return $run;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function screen(string $report, array $query = []): array
    {
        $props = [];
        $this->get(route('reports.show', [$report, ...$query]))->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<list<mixed>>
     */
    private function excel(string $report, array $query): array
    {
        $reader = new Reader;
        $reader->open($this->get(route('reports.export', [$report, ...$query, 'format' => 'xlsx']))->assertOk()->getFile()->getPathname());
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_values($row->toArray());
            }
        }

        $reader->close();

        return $rows;
    }

    public function test_the_register_matches_the_approved_payrolls(): void
    {
        $december = ['from' => '2026-12-01', 'to' => '2026-12-31'];
        $totals = $this->screen('payroll', $december)['totals'];
        $expected = [
            'basic' => 40000, 'premiums' => 2000.4, 'other_earnings' => 4000, 'gross' => 46000.4, 'unworked' => 1640.24, 'contributions' => 4201,
            'tax' => 801, 'other_deductions' => 1999, 'net' => 37359.16, 'employer' => 6941, 'cost' => 51301.16,
        ];

        $this->assertSame(2160.31, round(410.06 + 1050.25 + 200.25 + 499.75, 2));
        $this->assertEquals($expected, $totals);

        foreach (['departments', 'runs'] as $view) {
            $this->assertEquals($expected, $this->screen('payroll', ['view' => $view, ...$december])['totals'], $view);
        }

        // Excel shows the same amounts, in the last columns of the last row.
        $excel = $this->excel('payroll', $december);
        $this->assertEquals(array_values($expected), array_slice(end($excel), -11));
        $this->assertCount(4, $excel);
    }

    public function test_the_register_filters_by_payroll_department_and_name(): void
    {
        $year = ['from' => '2026-01-01', 'to' => '2026-12-31'];
        $props = $this->screen('payroll', $year);
        $this->assertCount(2, $props['runs']);

        $this->assertEquals(23000.2, $this->screen('payroll', [...$year, 'run' => $props['runs'][0]['id']])['totals']['gross']);
        $this->assertSame(['Finance'], array_column($this->screen('payroll', [...$year, 'department' => $this->ana->department_id])['rows']['data'], 'department'));
        $this->assertSame(['E-1'], array_column($this->screen('payroll', [...$year, 'search' => 'pena'])['rows']['data'], 'employee_number'));

        $foreign = DB::table('payroll_runs')->where('company_id', $this->otherCompany->id)->value('id');
        $this->assertSame(0, $this->screen('payroll', [...$year, 'run' => $foreign])['rows']['total']);
    }

    public function test_contributions_go_by_cut_off_and_tax_by_payday(): void
    {
        $november = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $this->assertEquals(['sss_employee' => 1000, 'sss_employer' => 2000, 'sss_ec' => 20, 'mpf_employee' => 50, 'mpf_employer' => 100, 'total' => 3170],
            $this->screen('contributions', ['view' => 'sss', ...$november])['totals']);
        $this->assertSame(0, $this->screen('contributions', ['view' => 'tax', ...$november])['rows']['total']);

        // Opens on December, the newest approved month. Both paydays are in it.
        $props = $this->screen('contributions', ['view' => 'tax']);
        $this->assertSame('2026-12-01', $props['period']['start']);
        $this->assertEquals(801, $props['totals']['tax']);

        $summary = $this->screen('contributions');
        $this->assertEquals([2, 2, 2, 2, 2], array_column($summary['rows']['data'], 'people'));
        $this->assertSame([1, 1], [$summary['rows']['data'][0]['missing'], $summary['rows']['data'][4]['missing']]);
        // The shares of one December payroll, and the tax of two paydays.
        $this->assertEquals(2100.5 + 3470.5 + 801, $summary['totals']['total']);
    }

    public function test_numbers_stay_masked_until_asked_for(): void
    {
        $sss = $this->screen('contributions', ['view' => 'sss'])['rows']['data'];
        $this->assertStringNotContainsString('3412345678', (string) json_encode($sss));
        $this->assertSame([null, '•••• 5678'], array_column($sss, 'sss_number'));

        $masked = $this->excel('contributions', ['view' => 'sss']);
        $this->assertSame(['SSS number', 'Missing', '•••• 5678'], array_column(array_slice($masked, 0, 3), 2));
        $this->assertSame('34-1234567-8', $this->excel('contributions', ['view' => 'sss', 'numbers' => 1])[2][2]);

        $stranger = Employee::factory()->create(['company_id' => $this->otherCompany->id, 'sss_number' => '9999999999']);
        $response = $this->postJson(route('reports.numbers'), ['field' => 'sss_number', 'employees' => [$this->ana->id, $stranger->id]])
            ->assertOk()->assertExactJson([$this->ana->id => '34-1234567-8']);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('Viewed the full SSS numbers of 1 employee in the government contributions report.', DB::table('audit_logs')->where('action', 'viewed')->value('description'));
        $this->postJson(route('reports.numbers'), ['field' => 'bank_account_number', 'employees' => [$this->ana->id]])->assertUnprocessable();
    }

    public function test_the_pdf_prints_the_figures_of_the_screen(): void
    {
        $query = new ReportQuery($this->company, 'employees', '2026-12-01', '2026-12-31');
        $table = (new PayrollReport)->table($query);
        $net = $table->column('net');
        $this->assertNotNull($net);
        $this->assertSame('37,359.16', ReportTable::text($net, $table->totals()['net']));

        foreach (['employees', 'departments', 'runs', 'loans'] as $view) {
            $this->get(route('reports.export', ['payroll', 'view' => $view, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }

        foreach ((new ContributionReport)->views() as $view) {
            $this->get(route('reports.export', ['contributions', 'view' => $view->key, 'format' => 'pdf']))->assertOk();
        }
    }

    public function test_loan_balances(): void
    {
        DB::table('payroll_loans')->insert([
            'company_id' => $this->company->id, 'employee_id' => $this->ana->id, 'type' => 'sss_loan', 'amount' => 12000, 'amortization' => 500.5, 'balance' => 10999, 'starts_on' => '2026-11-01',
        ]);
        $props = $this->screen('payroll', ['view' => 'loans']);

        $this->assertEquals(['amount' => 12000, 'collected' => 1001, 'balance' => 10999], $props['totals']);
        $this->assertSame('Active', $props['rows']['data'][0]['state']);
    }

    public function test_an_export_is_noted_without_private_details(): void
    {
        $this->get(route('reports.export', ['contributions', 'view' => 'sss', 'format' => 'pdf', 'numbers' => 1, 'search' => 'secret']))->assertOk();
        $note = (string) DB::table('audit_logs')->where('module', 'reports')->value('description');

        $this->assertSame('Exported the government contributions report (SSS, December 2026) to PDF, including full government numbers.', $note);
    }

    public function test_pages_open_before_the_payroll_migration(): void
    {
        foreach (['payroll_loan_entries', 'payroll_lines', 'payroll_items', 'payroll_adjustments', 'payroll_run_events', 'payroll_loans', 'payroll_runs'] as $table) {
            Schema::dropIfExists($table);
        }

        $this->get(route('reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('payroll', null));

        foreach (['payroll', 'contributions'] as $report) {
            foreach ($this->screen($report)['views'] as $view) {
                $props = $this->screen($report, ['view' => $view['key']]);
                $this->assertFalse($props['hasRecords'], $view['key']);
                $this->assertSame(0, $props['rows']['total']);
            }
        }
    }
}
