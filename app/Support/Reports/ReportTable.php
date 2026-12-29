<?php

namespace App\Support\Reports;

use App\Support\PrivateNumber;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The rows of a report. The page, Excel and PDF all read this one table, so
 * they always show the same figures.
 */
final readonly class ReportTable
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  list<array<string, string|int|float|null>>  $rows  By column key. Dates are Y-m-d, money is centavos
     * @param  string|null  $note  What the reader has to know about the figures
     * @param  bool  $hasRecords  False when there would be nothing to list without filters either
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public ?string $note = null,
        public bool $hasRecords = true,
    ) {}

    public function sorted(?string $key, bool $descending): self
    {
        $column = $this->column($key);

        if ($column === null) {
            return $this;
        }

        $rows = $this->rows;
        usort($rows, function (array $a, array $b) use ($column, $descending): int {
            [$x, $y] = [$a[$column->key] ?? null, $b[$column->key] ?? null];

            // Empty values go last in both directions.
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null);
            }

            $order = is_string($x) && is_string($y) ? strnatcasecmp($x, $y) : $x <=> $y;

            return $descending ? -$order : $order;
        });

        return new self($this->columns, $rows, $this->note, $this->hasRecords);
    }

    /**
     * Government numbers cannot be sorted by, as their order would hint at them.
     */
    public function column(?string $key): ?ReportColumn
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key && $column->type !== 'private') {
                return $column;
            }
        }

        return null;
    }

    /**
     * Add up the columns that have a total.
     *
     * @return array<string, int|float>
     */
    public function totals(): array
    {
        $totals = [];

        foreach ($this->columns as $column) {
            if ($column->total) {
                $totals[$column->key] = array_sum(array_map(fn (array $row) => $row[$column->key] ?? 0, $this->rows));
            }
        }

        return $totals;
    }

    /**
     * Get rows for the page. Government numbers are masked, money is in pesos.
     *
     * @param  list<array<string, string|int|float|null>>  $rows
     * @return list<array<string, string|int|float|null>>
     */
    public function forScreen(array $rows): array
    {
        return array_map(function (array $row): array {
            foreach ($this->columns as $column) {
                $value = $row[$column->key] ?? null;
                $row[$column->key] = match ($column->type) {
                    'private' => PrivateNumber::mask($value === null ? null : (string) $value),
                    'money' => $value === null ? null : (int) $value / 100,
                    default => $value,
                };
            }

            return $row;
        }, $rows);
    }

    /**
     * Get the rows as typed cells for a spreadsheet.
     *
     * @return iterable<list<string|int|float|DateTimeInterface|null>>
     */
    public function forSpreadsheet(bool $showNumbers): iterable
    {
        foreach ($this->rows as $row) {
            yield array_map(fn (ReportColumn $column) => self::cell($column, $row[$column->key] ?? null, $showNumbers), $this->columns);
        }
    }

    /**
     * @return list<string|int|float|DateTimeInterface|null>|null
     */
    public function totalsForSpreadsheet(): ?array
    {
        $totals = $this->totals();

        if ($totals === [] || $this->rows === []) {
            return null;
        }

        return array_map(
            fn (ReportColumn $column, int $index) => match (true) {
                $index === 0 => 'Total',
                isset($totals[$column->key]) => self::cell($column, $totals[$column->key], false),
                default => null,
            },
            $this->columns, array_keys($this->columns),
        );
    }

    private static function cell(ReportColumn $column, string|int|float|null $value, bool $showNumbers): string|int|float|DateTimeInterface|null
    {
        if ($value === null) {
            return $column->type === 'private' ? 'Missing' : null;
        }

        return match ($column->type) {
            'date' => CarbonImmutable::parse((string) $value, 'UTC'),
            'money' => (float) ((int) $value / 100),
            'days' => (float) $value,
            'private' => self::privateNumber($column, (string) $value, $showNumbers),
            default => $value,
        };
    }

    /**
     * Get a value as text for the PDF.
     */
    public static function text(ReportColumn $column, string|int|float|null $value, bool $showNumbers = false): string
    {
        if ($value === null) {
            return $column->type === 'private' ? 'Missing' : '';
        }

        return match ($column->type) {
            'date' => CarbonImmutable::parse((string) $value)->format('j M Y'),
            'money' => number_format((int) $value / 100, 2),
            'days' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            'count' => number_format((float) $value),
            'minutes' => sprintf('%d:%02d', intdiv((int) $value, 60), (int) $value % 60),
            'private' => self::privateNumber($column, (string) $value, $showNumbers),
            default => (string) $value,
        };
    }

    private static function privateNumber(ReportColumn $column, string $digits, bool $showNumbers): string
    {
        return (string) ($showNumbers ? PrivateNumber::format($column->key, $digits) : PrivateNumber::mask($digits));
    }
}
