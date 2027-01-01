<?php

namespace App\Support\BankRecon;

use DateTimeInterface;
use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use ZipArchive;

/**
 * Reads the rows of a bank statement file one at a time, as text.
 */
final class StatementFile
{
    public const int MAX_ROWS = 10000;

    /**
     * Columns read from each row. Bank exports have far fewer.
     */
    public const int MAX_COLUMNS = 40;

    /**
     * An xlsx file is a zip, so a small file can unpack to a huge one.
     */
    private const int MAX_UNPACKED_BYTES = 30 * 1024 * 1024;

    private const string UNREADABLE = 'This file could not be read. Download the statement again as CSV, Excel (.xlsx) or PDF.';

    /**
     * Get the rows by line number, from 1. Empty rows are left out. Only the
     * first sheet of an Excel file is read. A PDF gives the rows that
     * PdfStatement makes of it.
     *
     * @param  int|null  $limit  Stop after this line
     * @return Generator<int, list<string>>
     *
     * @throws StatementFileException
     */
    public static function rows(string $contents, string $extension, ?int $limit = null): Generator
    {
        if ($extension === 'pdf') {
            // Read as a whole: a PDF with one unclear row is refused.
            foreach (PdfStatement::rows($contents) as $line => $cells) {
                if ($limit !== null && $line > $limit) {
                    break;
                }

                yield $line => $cells;
            }

            return;
        }

        $isZip = str_starts_with($contents, "PK\x03\x04");

        if ($extension === 'xlsx' ? ! $isZip : ($isZip || str_contains($contents, "\0"))) {
            throw new StatementFileException(self::UNREADABLE);
        }

        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            // The byte order mark would end up in the first column name.
            $contents = substr($contents, 3);
        }

        if ($extension === 'csv' && ! mb_check_encoding($contents, 'UTF-8')) {
            // Older Excel versions save CSV files as Windows-1252.
            $contents = (string) mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'soa');
        $reader = null;

        try {
            try {
                file_put_contents($path, $contents);
                unset($contents);

                if ($extension === 'xlsx') {
                    self::checkUnpackedSize($path);
                    $reader = new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
                } else {
                    $reader = new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
                }

                $reader->open($path);
                $sheets = $reader->getSheetIterator();
                $sheets->rewind();
                $rows = $sheets->valid() ? $sheets->current()->getRowIterator() : null;
                $rows?->rewind();
            } catch (StatementFileException $exception) {
                throw $exception;
            } catch (Throwable) {
                // The reader's own message may quote cells, so do not keep it.
                throw new StatementFileException(self::UNREADABLE);
            }

            $line = 0;

            while ($rows?->valid()) {
                if (++$line > ($limit ?? self::MAX_ROWS)) {
                    if ($limit === null) {
                        throw new StatementFileException('This file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
                    }

                    break;
                }

                $cells = array_map(self::text(...), array_slice(array_values($rows->current()->toArray()), 0, self::MAX_COLUMNS));

                if (implode('', $cells) !== '') {
                    yield $line => $cells;
                }

                try {
                    $rows->next();
                } catch (Throwable) {
                    throw new StatementFileException(self::UNREADABLE);
                }
            }
        } finally {
            try {
                $reader?->close();
            } catch (Throwable) {
                // Nothing to close.
            }

            @unlink($path);
        }
    }

    private static function checkUnpackedSize(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new StatementFileException(self::UNREADABLE);
        }

        $size = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $size += $zip->statIndex($index)['size'] ?? 0;
        }

        $zip->close();

        if ($size > self::MAX_UNPACKED_BYTES) {
            throw new StatementFileException('This file is too large to read. Remove pictures and extra sheets, or split it.');
        }
    }

    private static function text(mixed $value): string
    {
        $text = match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            is_scalar($value) => (string) $value,
            default => '',
        };

        return mb_substr((string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $text), 0, 500);
    }
}
