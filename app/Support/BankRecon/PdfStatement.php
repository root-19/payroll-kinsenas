<?php

namespace App\Support\BankRecon;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads the "Account Activities" PDF of online banking: a table of Date,
 * Counterparty, Description and Amount, with text that wraps inside a row.
 * The rows come out the way a spreadsheet file gives them, so the same import
 * takes them. A PDF that cannot be read completely is refused as a whole.
 */
final class PdfStatement
{
    /**
     * The column names of the rows that are handed on.
     */
    public const array HEADERS = ['Account number', 'Date', 'Counterparty', 'Description', 'Amount', 'Reference'];

    private const string USE_CSV = ' Download the CSV export from your online banking and upload that instead.';

    /**
     * Text this close to a column's left edge, in points, is in that column.
     */
    private const float EDGE = 3.0;

    /**
     * The setup that goes with the rows. Money out is a negative amount.
     */
    public static function mapping(): StatementMapping
    {
        return new StatementMapping(1, 'mdy', [
            ...array_fill_keys(StatementMapping::FIELDS, null),
            'date' => 1, 'counterparty' => 2, 'description' => 3, 'amount' => 4, 'reference' => 5,
        ]);
    }

    /**
     * Get the column names and then every transaction, by line number from 1.
     * Of the account number only the last four digits are kept.
     *
     * @return array<int, list<string>>
     *
     * @throws StatementFileException
     */
    public static function rows(string $contents): array
    {
        if (! str_starts_with(ltrim(substr($contents, 0, 1024)), '%PDF-')) {
            throw new StatementFileException('This file is not a PDF.'.self::USE_CSV);
        }

        try {
            $config = new Config;
            $config->setRetainImageContent(false);
            $pages = (new Parser([], $config))->parseContent($contents)->getPages();
            $items = array_values(array_map(fn ($page): array => self::items(array_values($page->getDataTm())), $pages));
        } catch (Throwable $exception) {
            throw new StatementFileException(str_contains(strtolower($exception->getMessage()), 'secured')
                ? 'This PDF is protected with a password, so it cannot be read.'.self::USE_CSV
                : 'This PDF could not be read.'.self::USE_CSV);
        }

        if (array_filter($items) === []) {
            throw new StatementFileException('This PDF holds no text. It looks like a scan or a picture.'.self::USE_CSV);
        }

        $text = implode(' ', array_column(array_merge(...$items), 'text'));

        if (preg_match('/(?:Account number:?|BBAN)\s*(\d{6,})/i', $text, $account) !== 1) {
            throw new StatementFileException(self::unknownLayout());
        }

        $masked = '****'.substr($account[1], -4);
        $rows = [1 => self::HEADERS];

        foreach (self::transactions($items) as $row) {
            $rows[] = [$masked, ...$row];
        }

        if (count($rows) === 1) {
            throw new StatementFileException(self::unknownLayout());
        }

        if (count($rows) - 1 > StatementFile::MAX_ROWS) {
            throw new StatementFileException('This file has more than '.number_format(StatementFile::MAX_ROWS).' rows. Split it into smaller files.');
        }

        return $rows;
    }

    /**
     * The reference number, only where the description holds it in a way that
     * cannot be mistaken: "IBTD 000045670123" is a transfer from another bank
     * with that number. Nothing is made up for the other descriptions.
     */
    public static function reference(string $description): string
    {
        return preg_match('/^IBTD\s+(\d{6,})$/i', trim($description), $parts) === 1 ? $parts[1] : '';
    }

    /**
     * @param  list<array<int, mixed>>  $data  Pieces of text with their place on the page
     * @return list<array{x: float, y: float, text: string}>
     */
    private static function items(array $data): array
    {
        $items = [];

        foreach ($data as $piece) {
            if (is_array($piece[0] ?? null) && is_string($piece[1] ?? null) && trim($piece[1]) !== '') {
                $items[] = ['x' => (float) ($piece[0][4] ?? 0), 'y' => (float) ($piece[0][5] ?? 0), 'text' => $piece[1]];
            }
        }

        return $items;
    }

    /**
     * @param  list<list<array{x: float, y: float, text: string}>>  $pages
     * @return list<array{string, string, string, string, string}> Date, counterparty, description, signed amount, reference
     */
    private static function transactions(array $pages): array
    {
        $rows = [];
        $row = null;

        foreach ($pages as $items) {
            $columns = self::columns($items);

            if ($columns === null) {
                // A last page may hold only closing text, but no page may
                // hold rows that are passed over.
                if (array_filter($items, fn (array $item) => StatementMapping::date($item['text'], 'mdy') !== null && strlen(trim($item['text'])) <= 14) !== [] && $rows === [] && $row === null) {
                    throw new StatementFileException(self::unknownLayout());
                }

                continue;
            }

            foreach ($items as $item) {
                // Above the table is the page header, and the page number is
                // on a line of its own.
                if ($item['y'] >= $columns['top'] - 1 || abs($item['y'] - $columns['footer']) < 2) {
                    continue;
                }

                $text = $item['text'];

                if ($item['x'] < $columns['counterparty'] - self::EDGE) {
                    if ($row !== null) {
                        $rows[] = self::finish($row, count($rows) + 1);
                    }

                    $row = ['date' => trim($text), 'counterparty' => '', 'description' => '', 'amount' => []];
                } elseif ($row === null) {
                    throw new StatementFileException(self::unknownLayout());
                } elseif (abs($item['x'] - $columns['counterparty']) <= self::EDGE) {
                    // A wrapped line keeps its own space, or has none to give.
                    $row['counterparty'] .= $text;
                } elseif (abs($item['x'] - $columns['description']) <= self::EDGE) {
                    $row['description'] .= $text;
                } elseif ($item['x'] > $columns['description'] + self::EDGE) {
                    $row['amount'][] = trim($text);
                } else {
                    throw new StatementFileException(self::unknownLayout());
                }
            }
        }

        if ($row !== null) {
            $rows[] = self::finish($row, count($rows) + 1);
        }

        return $rows;
    }

    /**
     * Find where the columns of a page start, from its row of column names.
     *
     * @param  list<array{x: float, y: float, text: string}>  $items
     * @return array{top: float, footer: float, counterparty: float, description: float}|null
     */
    private static function columns(array $items): ?array
    {
        $footer = -100.0;

        foreach ($items as $item) {
            if (trim($item['text']) === 'Page') {
                $footer = $item['y'];
            }
        }

        foreach ($items as $date) {
            if (trim($date['text']) !== 'Date') {
                continue;
            }

            $named = [];

            foreach ($items as $item) {
                if (abs($item['y'] - $date['y']) < 2) {
                    $named[trim($item['text'])] = $item['x'];
                }
            }

            if (isset($named['Counterparty'], $named['Description'], $named['Amount'])
                && $date['x'] < $named['Counterparty'] && $named['Counterparty'] < $named['Description'] && $named['Description'] < $named['Amount']) {
                return ['top' => $date['y'], 'footer' => $footer, 'counterparty' => $named['Counterparty'], 'description' => $named['Description']];
            }
        }

        return null;
    }

    /**
     * @param  array{date: string, counterparty: string, description: string, amount: list<string>}  $row
     * @return array{string, string, string, string, string}
     */
    private static function finish(array $row, int $number): array
    {
        $date = StatementMapping::date($row['date'], 'mdy');
        $isAmount = count($row['amount']) === 1 && preg_match('/^(-?)PHP(\d{1,3}(?:,\d{3})*\.\d{2})$/', $row['amount'][0], $parts) === 1;

        if ($date === null || ! $isAmount) {
            throw new StatementFileException("Transaction {$number} of this PDF has no clear date or amount, so nothing was read.".self::USE_CSV);
        }

        $description = trim((string) preg_replace('/\s+/', ' ', $row['description']));

        return [
            $date,
            trim((string) preg_replace('/\s+/', ' ', $row['counterparty'])),
            $description,
            $parts[1].str_replace(',', '', $parts[2]),
            self::reference($description),
        ];
    }

    private static function unknownLayout(): string
    {
        return 'This PDF is not laid out like the Account Activities statement that can be read here.'.self::USE_CSV;
    }
}
