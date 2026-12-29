<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Models\Company;
use App\Support\Audit\Audit;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use ZipArchive;

/**
 * Reads and checks an employee spreadsheet. Checking never saves anything.
 */
final class EmployeeImport
{
    public const int MAX_ROWS = 500;

    /**
     * Rows to look at before giving up, counting empty ones.
     */
    private const int MAX_LINES = 2000;

    /**
     * An xlsx file is a zip, so a small file can unpack to a huge one.
     */
    private const int MAX_UNPACKED_BYTES = 30 * 1024 * 1024;

    private const string UNREADABLE = 'This file could not be read. Save it as .xlsx or CSV and try again.';

    /**
     * @param  list<array{line: int, name: string, data: array<string, mixed>, errors: list<array{column: string, message: string}>}>  $rows
     */
    private function __construct(private readonly Company $company, public readonly array $rows) {}

    /**
     * @throws EmployeeImportException
     */
    public static function check(Company $company, string $contents, string $extension): self
    {
        return new self($company, self::checkRows($company, self::read($contents, $extension)));
    }

    public function hasErrors(): bool
    {
        foreach ($this->rows as $row) {
            if ($row['errors'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Save every row, or none of them.
     */
    public function save(): int
    {
        DB::transaction(function (): void {
            Audit::quietly(function (): void {
                foreach ($this->rows as $row) {
                    $this->company->employees()->create(EmployeeRules::attributes($row['data']));
                }
            });

            Audit::record(
                AuditModule::Employees, AuditAction::Imported,
                'Imported '.Audit::count(count($this->rows), 'employee').' from a file.',
            );
        });

        return count($this->rows);
    }

    /**
     * @return array<int, array<string, string>> Rows by line number
     */
    private static function read(string $contents, string $extension): array
    {
        $isZip = str_starts_with($contents, "PK\x03\x04");

        if ($extension === 'xlsx' ? ! $isZip : ($isZip || str_contains($contents, "\0"))) {
            throw new EmployeeImportException(self::UNREADABLE);
        }

        if ($extension === 'csv' && ! mb_check_encoding($contents, 'UTF-8')) {
            // Older Excel versions save CSV files as Windows-1252, which
            // matters for names such as Peña.
            $contents = (string) mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'emp');

        try {
            file_put_contents($path, $contents);

            return self::readRows($path, $extension);
        } catch (EmployeeImportException $exception) {
            throw $exception;
        } catch (Throwable) {
            // The reader's own message may quote cells, so do not keep it.
            throw new EmployeeImportException(self::UNREADABLE);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function readRows(string $path, string $extension): array
    {
        if ($extension === 'xlsx') {
            self::checkUnpackedSize($path);
            $reader = new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        } else {
            $reader = new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        }

        $reader->open($path);
        $columns = null;
        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    if (++$line > self::MAX_LINES) {
                        break;
                    }

                    $values = array_map(self::text(...), array_values($row->toArray()));

                    if (implode('', $values) === '') {
                        continue;
                    }

                    if ($columns === null) {
                        $columns = self::matchColumns($values);

                        continue;
                    }

                    $data = [];

                    foreach ($columns as $index => $column) {
                        $data[$column] = $values[$index] ?? '';
                    }

                    if (str_starts_with(strtoupper($data['employee_number']), EmployeeSpreadsheet::EXAMPLE_PREFIX)) {
                        continue;
                    }

                    if (count($rows) === self::MAX_ROWS) {
                        throw new EmployeeImportException('This file has more than '.self::MAX_ROWS.' employees. Split it into smaller files.');
                    }

                    $rows[$line] = $data;
                }

                break;
            }
        } finally {
            $reader->close();
        }

        if ($rows === []) {
            throw new EmployeeImportException('This file has no employees. Add them below the column names, on the first sheet.');
        }

        return $rows;
    }

    private static function checkUnpackedSize(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new EmployeeImportException(self::UNREADABLE);
        }

        $size = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $size += $zip->statIndex($index)['size'] ?? 0;
        }

        $zip->close();

        if ($size > self::MAX_UNPACKED_BYTES) {
            throw new EmployeeImportException('This file is too large to read. Remove pictures and extra sheets, or split it.');
        }
    }

    /**
     * @param  list<string>  $headers
     * @return array<int, string> Column keys by position
     */
    private static function matchColumns(array $headers): array
    {
        $normalize = fn (string $header): string => (string) preg_replace('/[^a-z]/', '', strtolower($header));
        $known = array_flip(array_map($normalize, EmployeeColumns::all()));
        $columns = [];

        foreach ($headers as $index => $header) {
            $key = $known[$normalize($header)] ?? null;

            if ($key === null) {
                continue;
            }

            if (in_array($key, $columns, true)) {
                throw new EmployeeImportException("The column \"{$header}\" appears more than once.");
            }

            $columns[$index] = $key;
        }

        $missing = array_diff(EmployeeColumns::REQUIRED, $columns);

        if ($missing !== []) {
            $names = implode(', ', array_map(fn (string $key) => EmployeeColumns::all()[$key], $missing));

            throw new EmployeeImportException("These columns are missing: {$names}. Use the column names from the template.");
        }

        return $columns;
    }

    /**
     * Read a cell as text, without losing digits of long numbers.
     */
    private static function text(mixed $value): string
    {
        $text = match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            is_scalar($value) => (string) $value,
            default => '',
        };

        $text = (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $text);

        // Undo the quote our CSV export puts before =, +, - and @.
        return preg_match('/^\'\s*[=+\-@]/', $text) === 1 ? substr($text, 1) : $text;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return list<array{line: int, name: string, data: array<string, mixed>, errors: list<array{column: string, message: string}>}>
     */
    private static function checkRows(Company $company, array $rows): array
    {
        $lower = fn (string $text): string => mb_strtolower($text);
        $taken = $company->employees()->pluck('employee_number')
            ->mapWithKeys(fn (string $number) => [$lower($number) => 0])->all();
        $departments = $company->departments()->get()->keyBy(fn ($department) => $lower($department->name));
        $positions = $company->positions()->get()
            ->keyBy(fn ($position) => $position->department_id.'|'.$lower($position->title));

        $columns = EmployeeColumns::all();
        $rules = EmployeeRules::rules();
        $messages = EmployeeRules::messages();
        $checked = [];

        foreach ($rows as $line => $row) {
            $data = self::parse($row);
            $errors = array_map(
                fn (array $fieldMessages): string => $fieldMessages[0],
                Validator::make($data, $rules, $messages)->errors()->messages(),
            );

            $number = $lower($row['employee_number']);

            if ($number !== '' && isset($taken[$number])) {
                $errors['employee_number'] ??= $taken[$number] === 0
                    ? 'An employee in Kinsena already has this ID.'
                    : "Row {$taken[$number]} of this file has the same ID.";
            }

            $taken[$number] ??= $line;

            $departmentName = $row['department'] ?? '';
            $positionTitle = $row['position'] ?? '';
            $department = $departments->get($lower($departmentName));
            $position = $department === null ? null : $positions->get($department->id.'|'.$lower($positionTitle));

            if ($departmentName !== '' && $department === null) {
                $errors['department'] = "There is no department named \"{$departmentName}\". Add it first, or correct the name.";
            } elseif ($department?->is_active === false) {
                $errors['department'] = "The department \"{$department->name}\" is inactive.";
            }

            if ($positionTitle !== '' && $departmentName === '') {
                $errors['position'] = 'Fill in the department of this position.';
            } elseif ($positionTitle !== '' && $department !== null && $position === null) {
                $errors['position'] = "{$department->name} has no position named \"{$positionTitle}\". Add it first, or correct the name.";
            } elseif ($position?->is_active === false) {
                $errors['position'] = "The position \"{$position->title}\" is inactive.";
            }

            $checked[] = [
                'line' => $line,
                'name' => trim("{$row['first_name']} {$row['last_name']}"),
                'data' => [
                    ...array_intersect_key($data, $rules),
                    'department_id' => $department?->id,
                    'position_id' => $position?->id,
                ],
                'errors' => array_map(
                    fn (string $field, string $message) => ['column' => $columns[$field] ?? $field, 'message' => $message],
                    array_keys($errors),
                    array_values($errors),
                ),
            ];
        }

        return $checked;
    }

    /**
     * Turn the text of one row into the values the form would send.
     *
     * @param  array<string, string>  $row
     * @return array<string, string|null>
     */
    private static function parse(array $row): array
    {
        $data = array_map(fn (string $value) => $value === '' ? null : $value, $row);

        foreach (['date_hired', 'regularized_on', 'end_date'] as $field) {
            $data[$field] = self::date($data[$field] ?? null);
        }

        foreach ([
            'employment_status' => EmploymentStatus::cases(),
            'status' => EmployeeStatus::cases(),
            'salary_type' => SalaryType::cases(),
        ] as $field => $cases) {
            $data[$field] = self::choice($data[$field] ?? null, $cases);
        }

        $data['status'] ??= EmployeeStatus::Active->value;

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $data['basic_pay'] ?? '') === 1) {
            $data['basic_pay'] = str_replace(',', '', (string) $data['basic_pay']);
        }

        return $data;
    }

    private static function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        foreach (['!Y-m-d', '!m/d/Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);

            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }

    /**
     * Match a label or stored value, whatever its case and punctuation.
     *
     * @param  array<int, EmploymentStatus|EmployeeStatus|SalaryType>  $cases
     */
    private static function choice(?string $value, array $cases): ?string
    {
        $normalize = fn (string $text): string => (string) preg_replace('/[^a-z]/', '', strtolower($text));

        foreach ($cases as $case) {
            if ($value !== null && $normalize($value) === $normalize($case->value)) {
                return $case->value;
            }
        }

        return $value;
    }
}
