<?php

namespace Tests\Feature\Reports;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\Reports\EmployeeReport;
use App\Support\Reports\ReportColumn;
use App\Support\Reports\ReportQuery;
use App\Support\Reports\ReportTable;
use App\Support\SafeSpreadsheet;
use DateTimeInterface;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Leave\LeaveTestCase;

class ReportTest extends LeaveTestCase
{
    private Department $finance;

    private Employee $ana;

    private Employee $ben;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->finance, $position] = $this->job();
        $this->ana = $this->employee([
            'employee_number' => 'E-1', 'first_name' => 'Ana', 'last_name' => 'Peña', 'middle_name' => null, 'suffix' => null,
            'department_id' => $this->finance->id, 'position_id' => $position->id,
            'employment_status' => 'regular', 'status' => 'active', 'date_hired' => '2024-01-08',
        ]);
        $this->ben = $this->employee([
            'employee_number' => 'E-2', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'middle_name' => null, 'suffix' => null,
            'employment_status' => 'probationary', 'status' => 'active', 'date_hired' => '2026-05-04',
        ]);
        $this->employee([
            'employee_number' => 'E-3', 'first_name' => 'Carla', 'last_name' => 'Diaz', 'middle_name' => null, 'suffix' => null,
            'employment_status' => 'regular', 'status' => 'resigned', 'date_hired' => '2023-01-09', 'end_date' => '2026-05-29',
        ]);
        Employee::factory()->create(['company_id' => $this->otherCompany->id, 'last_name' => 'Stranger', 'date_hired' => '2026-05-04']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function screen(string $report, array $query = []): array
    {
        $props = [];
        $this->get(route('reports.show', [$report, ...$query]))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $page->component('reports/show');
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<list<mixed>>
     */
    private function excel(string $report, array $query = []): array
    {
        $response = $this->get(route('reports.export', [$report, ...$query, 'format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
        $reader = new Reader;
        $reader->open($response->getFile()->getPathname());
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_values($row->toArray());
            }
        }

        $reader->close();

        return $rows;
    }

    public function test_the_hub_opens_without_any_payroll(): void
    {
        $this->get(route('reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('reports/index')->where('month.start', '2026-06-01')->has('cutoff.start'));
    }

    public function test_the_master_list_follows_its_filters(): void
    {
        $this->assertSame(['Cruz, Ben', 'Peña, Ana'], array_column($this->screen('employees')['rows']['data'], 'name'));
        $this->assertSame(3, $this->screen('employees', ['status' => 'any'])['rows']['total']);
        $this->assertSame(['Diaz, Carla'], array_column($this->screen('employees', ['status' => 'resigned'])['rows']['data'], 'name'));
        $this->assertSame(['Peña, Ana'], array_column($this->screen('employees', ['department' => $this->finance->id])['rows']['data'], 'name'));
        $this->assertSame(0, $this->screen('employees', ['search' => 'Stranger', 'status' => 'any'])['rows']['total']);
    }

    public function test_headcount_adds_up(): void
    {
        $props = $this->screen('employees', ['view' => 'headcount']);

        $this->assertSame(['Finance', 'No department'], array_column($props['rows']['data'], 'department'));
        $this->assertSame([1, 1], array_column($props['rows']['data'], 'total'));
        $this->assertSame(2, $props['totals']['total']);
        $this->assertSame(1, $props['totals']['type_probationary']);
    }

    public function test_hires_and_exits_fall_inside_the_period(): void
    {
        $may = ['view' => 'movement', 'from' => '2026-05-01', 'to' => '2026-05-31'];
        $rows = $this->screen('employees', $may)['rows']['data'];

        $this->assertSame([['Cruz, Ben', 'Hired', '2026-05-04'], ['Diaz, Carla', 'Resigned', '2026-05-29']],
            array_map(fn (array $row) => [$row['name'], $row['movement'], $row['date']], $rows));
        $this->assertSame(0, $this->screen('employees', [...$may, 'from' => '2026-05-05', 'to' => '2026-05-28'])['rows']['total']);
    }

    public function test_leave_totals_agree_on_screen_and_in_excel(): void
    {
        $type = $this->type();
        $this->balance($this->ana, $type, 5);
        $this->approved($this->ana, $type, '2026-06-08', '2026-06-09');
        $this->filed($this->ana, $type, '2026-06-30', '2026-07-01');

        $balances = $this->screen('leave', ['search' => 'Ana']);
        $row = $balances['rows']['data'][0];
        $this->assertEquals([5, 2, 2, 1], [$row['entitlement'], $row['used'], $row['pending'], $row['available']]);

        $june = ['view' => 'usage', 'from' => '2026-06-01', 'to' => '2026-06-30'];
        $screen = $this->screen('leave', $june);
        $excel = $this->excel('leave', $june);
        $this->assertEquals(['approved' => 2, 'pending' => 1], $screen['totals']);
        $this->assertSame('Total', end($excel)[0]);
        $this->assertEquals([2, 1], array_slice(end($excel), -2));
        $this->assertEquals([2, 1], array_slice($excel[1], -2));

        $types = $this->screen('leave', ['view' => 'types', 'from' => '2026-06-01', 'to' => '2026-06-30']);
        $this->assertEquals([1, 2, 2, 1], array_values(array_intersect_key($types['rows']['data'][0], array_flip(['employees', 'requests', 'approved', 'pending']))));
    }

    public function test_excel_has_real_dates_and_the_screen_rows(): void
    {
        $excel = $this->excel('employees', ['sort' => 'date_hired']);

        $this->assertSame(['Name', 'Peña, Ana', 'Cruz, Ben'], array_column($excel, 0));
        $this->assertInstanceOf(DateTimeInterface::class, $excel[1][5]);
        $this->assertSame('2024-01-08', $excel[1][5]->format('Y-m-d'));
    }

    public function test_pdf_downloads(): void
    {
        foreach (['employees', 'leave'] as $report) {
            $response = $this->get(route('reports.export', [$report, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($response->getFile()->getPathname()));
        }
    }

    public function test_screen_excel_and_pdf_format_the_same_amount(): void
    {
        $money = new ReportColumn('net', 'Net', 'money', total: true);
        $number = new ReportColumn('sss_number', 'SSS', 'private');
        $table = new ReportTable([new ReportColumn('name', 'Name'), $money, $number], [
            ['name' => 'A', 'net' => 1234567, 'sss_number' => '3412345678'], ['name' => 'B', 'net' => 33, 'sss_number' => null],
        ]);

        $this->assertSame(12345.67, $table->forScreen($table->rows)[0]['net']);
        $this->assertSame(12345.67, [...$table->forSpreadsheet(false)][0][1]);
        $this->assertSame('12,345.67', ReportTable::text($money, 1234567));
        $this->assertEquals(['Total', 12346, null], $table->totalsForSpreadsheet());
        $this->assertStringNotContainsString('341234', (string) $table->forScreen($table->rows)[0]['sss_number']);
        $this->assertStringNotContainsString('341234', (string) [...$table->forSpreadsheet(false)][0][2]);
        $this->assertSame('3412345678', preg_replace('/\D/', '', (string) [...$table->forSpreadsheet(true)][0][2]));
        $this->assertNull($table->column('sss_number'));
    }

    public function test_formulas_are_not_run_by_spreadsheets(): void
    {
        $this->ana->update(['last_name' => '=1+1']);
        $path = (string) tempnam(sys_get_temp_dir(), 'rep');
        $table = (new EmployeeReport)->table(new ReportQuery($this->company, 'list', '2026-06-01', '2026-06-01', null, null, 'current', null));
        SafeSpreadsheet::write($path, 'csv', 'x', ['Name'], $table->forSpreadsheet(false));

        $this->assertDoesNotMatchRegularExpression('/^"?=/m', (string) file_get_contents($path));
        unlink($path);
    }

    public function test_wrong_periods_are_explained(): void
    {
        $period = fn (string $from, string $to) => $this->screen('employees', ['view' => 'movement', 'from' => $from, 'to' => $to])['period']['error'];

        $this->assertNull($period('2026-01-01', '2026-12-31'));
        $this->assertNotNull($period('2026-02-01', '2026-01-01'));
        $this->assertNotNull($period('2020-01-01', '2026-01-01'));
        $this->assertNotNull($period('nonsense', '2026-01-01'));
    }

    public function test_only_the_owner_may_open_reports(): void
    {
        $employee = User::factory()->create();
        $employee->forceFill(['company_id' => $this->company->id, 'role' => 'employee', 'employee_id' => $this->ana->id])->save();

        foreach ([route('reports.index'), route('reports.show', 'employees'), route('reports.export', ['leave', 'format' => 'pdf'])] as $url) {
            $response = $this->actingAs($employee)->get($url);
            $this->assertContains($response->status(), [403, 404], $url);
            $this->assertStringNotContainsString('Peña', (string) $response->getContent());
        }

        $this->app['auth']->forgetGuards();
        $this->get(route('reports.index'))->assertRedirect(route('login'));
        $this->actingAs($this->user)->get('/reports/unknown')->assertNotFound();
    }
}
