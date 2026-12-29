<?php

namespace Tests\Feature\Employees;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

class EmployeeSpreadsheetTest extends EmployeeTestCase
{
    private const string HEADER = 'Employee ID,First Name,Last Name,Date Hired,Employment Status,Salary Type,Basic Salary';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $contents, string $name = 'employees.csv'): TestResponse
    {
        return $this->post(route('employees.import.store'), ['file' => UploadedFile::fake()->createWithContent($name, $contents)]);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function contents(TestResponse $response): string
    {
        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return (string) file_get_contents($response->baseResponse->getFile()->getPathname());
    }

    /**
     * @return list<list<mixed>>
     */
    private function sheet(string $contents): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $contents);

        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertStringNotContainsString('<f>', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_values($row->toArray());
            }

            break;
        }

        $reader->close();
        unlink($path);

        return $rows;
    }

    public function test_a_file_is_previewed_first_and_saved_after_confirming(): void
    {
        [$department, $position] = $this->job();

        $this->upload(self::HEADER.",Department,Position,TIN,Bank Account Number\n"
            .'0007,Ana,Peña,2025-02-03,Regular,Monthly,"25,000.50",finance,ACCOUNTANT,012-345-678-000,0011223344'."\n\n"
            ."0008,Ben,Cruz,02/28/2025,project based,daily,700,,,,\n")
            ->assertSessionHasNoErrors()->assertRedirect(route('employees.import.show'));

        $this->assertSame(0, Employee::query()->count());

        [$file] = Storage::disk('local')->files('employee-imports');
        $this->assertStringNotContainsString('0011223344', (string) Storage::disk('local')->get($file));

        $this->get(route('employees.import.show'))
            ->assertInertia(fn (Assert $page) => $page->component('employees/import')
                ->where('preview.validCount', 2)->where('preview.invalid', [])->where('preview.valid.1.line', 4))
            ->assertDontSee('0011223344')->assertDontSee('25000');

        $this->post(route('employees.import.confirm'))->assertRedirect(route('employees.index', ['status' => 'any']));

        $ana = Employee::query()->where('employee_number', '0007')->sole();
        $this->assertSame('Peña', $ana->last_name);
        $this->assertSame('012345678000', $ana->tin);
        $this->assertSame('0011223344', $ana->bank_account_number);
        $this->assertSame($department->id, $ana->department_id);
        $this->assertSame($position->id, $ana->position_id);
        $this->assertSame('2025-02-28', Employee::query()->where('employee_number', '0008')->sole()->date_hired->toDateString());
        $this->assertSame([], Storage::disk('local')->files('employee-imports'));

        // A second confirm has nothing left to import.
        $this->post(route('employees.import.confirm'))->assertRedirect(route('employees.import.show'));
        $this->assertSame(2, Employee::query()->count());
    }

    public function test_errors_are_listed_by_row_and_column_and_block_the_import(): void
    {
        $this->employee(['employee_number' => 'E-1']);
        $this->job();
        Department::factory()->create(['company_id' => $this->otherCompany->id, 'name' => 'Secret']);

        $this->upload(self::HEADER.",Department,Position,SSS Number\n"
            ."e-1,Ana,Cruz,2025-02-03,Regular,Monthly,25000,,,\n"
            ."E-2,Ben,Cruz,2025-02-30,Boss,Monthly,abc,Secret,,12345\n"
            ."E-3,Cai,Cruz,2025-02-03,Regular,Monthly,25000,Finance,Agent,\n"
            ."E-3,Dan,,2025-02-03,Regular,Monthly,25000,,Accountant,\n"
            ."E-4,Eva,Cruz,2025-02-03,Regular,Monthly,25000,,,\n")->assertSessionHasNoErrors();

        $this->get(route('employees.import.show'))->assertInertia(fn (Assert $page) => $page
            ->where('preview.validCount', 1)
            ->where('preview.invalid', function ($rows): bool {
                $columns = collect($rows)->mapWithKeys(fn ($row) => [$row['line'] => collect($row['errors'])->pluck('column')->sort()->values()->all()]);

                return $columns->all() === [
                    2 => ['Employee ID'],
                    3 => ['Basic Salary', 'Date Hired', 'Department', 'Employment Status', 'SSS Number'],
                    4 => ['Position'],
                    5 => ['Employee ID', 'Last Name', 'Position'],
                ];
            }));

        $this->post(route('employees.import.confirm'))->assertRedirect(route('employees.import.show'));
        $this->assertSame(1, Employee::query()->count());

        $this->delete(route('employees.import.destroy'));
        $this->assertSame([], Storage::disk('local')->files('employee-imports'));
    }

    public function test_files_that_cannot_be_used_are_refused(): void
    {
        $this->upload('x', 'a.pdf')->assertSessionHasErrors('file');
        $this->upload('not a zip', 'a.xlsx')->assertSessionHasErrors('file');
        $this->upload("PK\x03\x04 broken", 'a.xlsx')->assertSessionHasErrors('file');
        $this->upload("a\0b", 'a.csv')->assertSessionHasErrors('file');
        $this->upload('')->assertSessionHasErrors('file');
        $this->upload(self::HEADER)->assertSessionHasErrors('file');
        $this->upload("Employee ID,First Name\n1,Ana")->assertSessionHasErrors('file');
        $this->upload(self::HEADER."\n".str_repeat("1,A,B,2025-02-03,Regular,Monthly,1\n", 501))->assertSessionHasErrors('file');
        $this->upload(self::HEADER."\n".str_repeat('x', 1100 * 1024))->assertSessionHasErrors('file');

        $this->assertSame([], Storage::disk('local')->files('employee-imports'));
    }

    public function test_older_excel_csv_files_keep_their_accents(): void
    {
        $this->upload((string) mb_convert_encoding(self::HEADER."\n1,Ana,Peña,2025-02-03,Regular,Monthly,25000\n", 'Windows-1252', 'UTF-8'));
        $this->post(route('employees.import.confirm'));

        $this->assertSame('Peña', Employee::query()->sole()->last_name);
    }

    public function test_a_pending_file_expires(): void
    {
        $this->upload(self::HEADER."\n1,Ana,Cruz,2025-02-03,Regular,Monthly,25000\n");
        $this->travel(2)->hours();

        $this->get(route('employees.import.show'))->assertInertia(fn (Assert $page) => $page->where('preview', null));
        $this->assertSame([], Storage::disk('local')->files('employee-imports'));
        $this->post(route('employees.import.confirm'));
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_the_template_lists_the_columns_and_its_example_is_skipped(): void
    {
        $this->job();
        $contents = $this->contents($this->get(route('employees.import.template')));

        $rows = $this->sheet($contents);
        $this->assertSame('Employee ID', $rows[0][0]);
        $this->assertSame('EXAMPLE-0001', $rows[1][0]);

        $this->upload($contents, 'template.xlsx')->assertSessionHasErrors([
            'file' => 'This file has no employees. Add them below the column names, on the first sheet.',
        ]);
        $this->post(route('employees.import.confirm'));
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_the_export_follows_the_filters_and_leaves_out_private_details(): void
    {
        $this->employee(['employee_number' => 'A-1', 'first_name' => 'Ana', 'tin' => '012345678', 'basic_pay' => '43210.00']);
        $this->employee(['employee_number' => 'B-2', 'status' => 'resigned', 'end_date' => '2026-01-01']);
        Employee::factory()->create(['company_id' => $this->otherCompany->id, 'employee_number' => 'Z-9']);

        $csv = $this->contents($this->get(route('employees.export', ['format' => 'csv'])));
        $this->assertStringContainsString('A-1', $csv);

        foreach (['B-2', 'Z-9', 'TIN', 'Basic Salary', '43210', '012-345-678'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $csv);
        }

        $rows = $this->sheet($this->contents($this->get(route('employees.export', ['status' => 'any', 'private' => 1]))));
        $this->assertCount(3, $rows);
        $ana = collect($rows)->firstWhere(0, 'A-1');
        $this->assertContains('012-345-678', $ana);
        $this->assertContains(43210, $ana);
    }

    public function test_browsers_and_proxies_are_told_not_to_keep_an_export(): void
    {
        $this->employee();

        foreach (['csv', 'xlsx'] as $format) {
            $header = (string) $this->get(route('employees.export', ['format' => $format]))->assertOk()->headers->get('Cache-Control');

            $this->assertStringContainsString('no-store', $header);
            $this->assertStringContainsString('private', $header);
            $this->assertStringNotContainsString('public', $header);
        }
    }

    public function test_exported_text_cannot_run_as_a_formula(): void
    {
        $this->employee(['first_name' => '=HYPERLINK("http://x")', 'last_name' => '@SUM(A1)', 'phone' => '+63 917 000 0000']);

        $csv = $this->contents($this->get(route('employees.export', ['format' => 'csv'])));
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
        $this->assertStringContainsString("'+63", $csv);

        // sheet() also checks that the file has no formula cells.
        $rows = $this->sheet($this->contents($this->get(route('employees.export'))));
        $this->assertContains('=HYPERLINK("http://x")', $rows[1]);
    }

    public function test_an_export_with_private_details_can_be_imported_again(): void
    {
        [$department, $position] = $this->job();
        $employee = $this->employee([
            'employee_number' => '0001', 'department_id' => $department->id, 'position_id' => $position->id, 'phone' => '+63 917 000 0000',
            'tin' => '001234567', 'pagibig_number' => '001234567890', 'bank_account_number' => '0099887766', 'basic_pay' => '25000.75',
        ]);

        foreach (['csv', 'xlsx'] as $format) {
            $contents = $this->contents($this->get(route('employees.export', ['format' => $format, 'private' => 1])));
            $this->company->employees()->delete();
            Employee::withTrashed()->get()->each->forceDelete();

            $this->upload($contents, "employees.{$format}")->assertSessionHasNoErrors();
            $this->post(route('employees.import.confirm'))->assertRedirect(route('employees.index', ['status' => 'any']));

            $copy = Employee::query()->sole();
            foreach (['employee_number', 'department_id', 'position_id', 'phone', 'tin', 'pagibig_number', 'bank_account_number', 'basic_pay'] as $field) {
                $this->assertSame($employee->{$field}, $copy->{$field}, "{$format}: {$field}");
            }
        }
    }
}
