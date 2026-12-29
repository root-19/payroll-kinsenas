<?php

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes one table to an Excel or CSV file, without cells that run as formulas.
 */
final class SafeSpreadsheet
{
    /**
     * @param  string  $format  xlsx or csv
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|DateTimeInterface|null>>  $rows  Numbers and dates keep their type in Excel
     * @param  list<string|int|float|DateTimeInterface|null>|null  $totals  A last row in bold
     */
    public static function write(string $path, string $format, string $sheet, array $headings, iterable $rows, ?array $totals = null): void
    {
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);

        if ($writer instanceof XlsxWriter) {
            $writer->getCurrentSheet()->setName($sheet)->setColumnWidthForRange(20, 1, max(1, count($headings)));
        }

        $bold = new Style(fontBold: true);
        $writer->addRow(new Row(array_map(fn (string $heading) => new StringCell($heading, $bold), $headings)));

        $styles = self::styles();

        foreach ($rows as $row) {
            $writer->addRow(self::row($row, $format, $styles));
        }

        if ($totals !== null) {
            $writer->addRow(self::row($totals, $format, self::styles(bold: true)));
        }

        $writer->close();
    }

    /**
     * @return array{text: Style, whole: Style, decimal: Style, date: Style}
     */
    private static function styles(bool $bold = false): array
    {
        return [
            'text' => new Style(fontBold: $bold, format: '@'),
            'whole' => new Style(fontBold: $bold, format: '0'),
            'decimal' => new Style(fontBold: $bold, format: '#,##0.00'),
            'date' => new Style(fontBold: $bold, format: 'yyyy-mm-dd'),
        ];
    }

    /**
     * @param  list<string|int|float|DateTimeInterface|null>  $values
     * @param  array{text: Style, whole: Style, decimal: Style, date: Style}  $styles
     */
    private static function row(array $values, string $format, array $styles): Row
    {
        return new Row(array_map(fn (string|int|float|DateTimeInterface|null $value) => match (true) {
            is_int($value) => new NumericCell($value, $styles['whole']),
            is_float($value) => new NumericCell($value, $styles['decimal']),
            $value instanceof DateTimeInterface => $format === 'csv'
                ? new StringCell($value->format('Y-m-d'), $styles['text'])
                : new DateTimeCell($value, $styles['date']),
            // Text cells are never run as formulas in Excel. CSV has no
            // cell types, so there the text itself has to be made safe.
            default => new StringCell($format === 'csv' ? self::withoutFormula((string) $value) : (string) $value, $styles['text']),
        }, $values));
    }

    /**
     * Spreadsheets run CSV text that starts with one of these as a formula.
     */
    private static function withoutFormula(string $value): string
    {
        return preg_match('/^\s*[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
