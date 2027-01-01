<?php

namespace App\Support\BankRecon;

use App\Models\BankImportPreset;

/**
 * Says which row holds the column names and which column is which, and turns
 * a row of the file into a transaction.
 */
final readonly class StatementMapping
{
    /**
     * Set either amount, or debit and credit. The indicator goes with amount:
     * it is the column that says Credit or Debit when the amount has no sign.
     */
    public const array FIELDS = ['date', 'reference', 'description', 'counterparty', 'debit', 'credit', 'amount', 'indicator', 'balance'];

    /**
     * Rows in which the column names are looked for.
     */
    public const int HEADER_ROWS = 30;

    /**
     * Words in a column name that give the field away, most telling first.
     */
    private const array HINTS = [
        'balance' => ['balance'],
        'debit' => ['debit', 'withdraw', 'money out', 'paid out'],
        'credit' => ['credit', 'deposit', 'money in', 'paid in'],
        'date' => ['transaction date', 'posting date', 'date'],
        'reference' => ['ref', 'transaction id', 'txn id', 'trace', 'check', 'cheque'],
        'description' => ['description', 'particular', 'detail', 'narrat', 'memo', 'remark'],
        'counterparty' => ['counter party name', 'counterparty name', 'counterparty', 'counter party', 'payee', 'payer', 'beneficiary', 'sender'],
        'amount' => ['amount'],
    ];

    /**
     * Names of a column that may say Credit or Debit on every row.
     */
    private const array INDICATOR_HINTS = ['indicator', 'credit debit', 'debit credit', 'dr cr', 'cr dr', 'type'];

    private const array SIDES = ['credit' => 'credit', 'cr' => 'credit', 'c' => 'credit', 'debit' => 'debit', 'dr' => 'debit', 'd' => 'debit'];

    private const array MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /**
     * @param  int  $headerRow  Line of the column names, from 1. Transactions are below it.
     * @param  string  $dateOrder  mdy or dmy, for dates such as 03/04/2026
     * @param  array<string, int|null>  $columns  Column positions by field, from 0
     */
    public function __construct(public int $headerRow, public string $dateOrder, public array $columns) {}

    /**
     * Work the setup out from the column names in the first rows.
     *
     * @param  array<int, list<string>>  $rows  The first rows by line number
     */
    public static function guess(array $rows): self
    {
        $headerRow = array_key_first($rows) ?? 1;
        $columns = array_fill_keys(self::FIELDS, null);
        $best = 1;

        foreach ($rows as $line => $cells) {
            $match = self::matchColumns($cells, array_filter($rows, fn (int $other) => $other > $line, ARRAY_FILTER_USE_KEY));
            $found = count(array_filter($match, fn (?int $column) => $column !== null));

            if ($match['date'] !== null && $found > $best) {
                [$headerRow, $columns, $best] = [$line, $match, $found];
            }
        }

        if ($columns['debit'] !== null || $columns['credit'] !== null) {
            $columns['amount'] = null;
        }

        if ($columns['amount'] === null) {
            $columns['indicator'] = null;
        }

        return new self($headerRow, self::guessDateOrder($rows, $headerRow, $columns['date']), $columns);
    }

    public static function fromPreset(BankImportPreset $preset): self
    {
        return new self($preset->header_row, $preset->date_order, [...array_fill_keys(self::FIELDS, null), ...$preset->columns]);
    }

    /**
     * Column names as they are compared between two files.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    public static function headerNames(array $cells): array
    {
        return array_map(fn (string $cell): string => mb_strtolower(trim($cell)), $cells);
    }

    /**
     * Determine if the setup was made for a file with these columns: every
     * column it uses has the same name in the same place. A setup saved
     * without its column names goes with a file that it can read.
     *
     * @param  list<string>|null  $savedHeaders
     * @param  array<int, list<string>>  $rows  The first rows by line number
     */
    public function goesWith(?array $savedHeaders, array $rows): bool
    {
        if (! isset($rows[$this->headerRow]) || ! $this->fits(max(array_map(count(...), $rows)))) {
            return false;
        }

        if ($savedHeaders === null) {
            foreach ($rows as $line => $cells) {
                try {
                    if ($line > $this->headerRow && $this->parse($cells) !== null) {
                        return true;
                    }
                } catch (StatementFileException) {
                    return false;
                }
            }

            return false;
        }

        $names = self::headerNames($rows[$this->headerRow]);

        foreach (array_filter($this->columns, is_int(...)) as $column) {
            if (($names[$column] ?? '') !== ($savedHeaders[$column] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine if a file with this many columns can be read with the setup.
     */
    public function fits(int $columnCount): bool
    {
        return max([-1, ...array_filter($this->columns, is_int(...))]) < $columnCount;
    }

    /**
     * @return array{header_row: int, date_order: string, columns: array<string, int|null>}
     */
    public function toArray(): array
    {
        return ['header_row' => $this->headerRow, 'date_order' => $this->dateOrder, 'columns' => $this->columns];
    }

    /**
     * Read one row. Rows without a date or an amount, such as a closing
     * balance or a page footer, are not transactions.
     *
     * @param  list<string>  $cells
     * @return array{date: string, reference: string|null, description: string|null, counterparty: string|null, debit: numeric-string, credit: numeric-string, balance: numeric-string|null}|null
     *
     * @throws StatementFileException When the row has an amount, but not whether it is a credit or a debit
     */
    public function parse(array $cells): ?array
    {
        $date = self::date($this->cell($cells, 'date'), $this->dateOrder);

        if ($date === null) {
            return null;
        }

        if ($this->columns['amount'] !== null) {
            $amount = self::money($this->cell($cells, 'amount'));

            if ($amount === null) {
                return null;
            }

            if ($this->columns['indicator'] !== null) {
                // Never guessed: a wrong side would put money on the wrong line.
                $word = $this->cell($cells, 'indicator');
                $side = self::SIDES[strtolower(trim($word, " \t."))] ?? throw new StatementFileException(
                    'the credit or debit column says "'.mb_substr($word, 0, 30).'". It has to say Credit or Debit (CR or DR, C or D).',
                );
                $amount = self::absolute($amount);
                $isOut = $side === 'debit';
            } else {
                // A bank statement shows money that left the account as negative.
                $isOut = bccomp($amount, '0', 2) < 0;
                $amount = self::absolute($amount);
            }

            $debit = $isOut ? $amount : '0.00';
            $credit = $isOut ? '0.00' : $amount;
        } else {
            $debit = self::money($this->cell($cells, 'debit'));
            $credit = self::money($this->cell($cells, 'credit'));

            if ($debit === null && $credit === null) {
                return null;
            }

            $debit = self::absolute($debit ?? '0.00');
            $credit = self::absolute($credit ?? '0.00');
        }

        $reference = mb_substr($this->cell($cells, 'reference'), 0, 100);
        $description = $this->cell($cells, 'description');
        $counterparty = mb_substr($this->cell($cells, 'counterparty'), 0, 200);

        return [
            'date' => $date,
            'reference' => $reference === '' ? null : $reference,
            'description' => $description === '' ? null : $description,
            'counterparty' => $counterparty === '' ? null : $counterparty,
            'debit' => $debit,
            'credit' => $credit,
            'balance' => self::money($this->cell($cells, 'balance')),
        ];
    }

    /**
     * Read an amount such as 1,500.00, ₱1500, -250.5 or (250.50).
     *
     * @return numeric-string|null With two decimals
     */
    public static function money(string $value): ?string
    {
        $isNegative = preg_match('/^\((.+)\)$/', trim($value), $inBrackets) === 1;
        $text = (string) preg_replace('/php|₱|[\s,\x{00A0}]/iu', '', $isNegative ? $inBrackets[1] : $value);

        if (preg_match('/^([+-]?)(\d{1,13}(?:\.\d*)?|\.\d+)(-?)$/', $text, $parts) !== 1) {
            return null;
        }

        $digits = '0'.$parts[2].(str_contains($parts[2], '.') ? '0' : '');

        if (! is_numeric($digits)) {
            return null;
        }

        $isNegative = $isNegative || $parts[1] === '-' || $parts[3] === '-';
        // bcadd cuts off the third decimal, so round half up first.
        $rounded = bcadd($digits, '0.005', 2);

        return $isNegative && bccomp($rounded, '0', 2) !== 0 ? bcmul($rounded, '-1', 2) : $rounded;
    }

    /**
     * Read a date such as 2026-01-15, 01/15/2026, 15-Jan-2026 or Jan 15, 2026.
     * A time after the date is ignored.
     *
     * @return string|null Y-m-d
     */
    public static function date(string $value, string $order): ?string
    {
        $value = trim($value);
        $year = $month = $day = 0;

        // Excel keeps a date as the number of days since 30 December 1899.
        if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1 && (int) $value >= 36526 && (int) $value <= 73050) {
            return gmdate('Y-m-d', ((int) $value - 25569) * 86400);
        }

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?!\d)/', $value, $parts) === 1) {
            [, $year, $month, $day] = array_map(intval(...), $parts);
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})(?!\d)/', $value, $parts) === 1) {
            [, $first, $second, $year] = array_map(intval(...), $parts);
            [$month, $day] = $order === 'dmy' ? [$second, $first] : [$first, $second];
        } elseif (preg_match('/^(\d{1,2})[-\s\/]([A-Za-z]{3})[A-Za-z]*\.?[-\s\/,]+(\d{4}|\d{2})(?!\d)/', $value, $parts) === 1) {
            [$day, $month, $year] = [(int) $parts[1], self::MONTHS[strtolower($parts[2])] ?? 0, (int) $parts[3]];
        } elseif (preg_match('/^([A-Za-z]{3})[A-Za-z]*\.?\s+(\d{1,2}),?\s+(\d{4}|\d{2})(?!\d)/', $value, $parts) === 1) {
            [$month, $day, $year] = [self::MONTHS[strtolower($parts[1])] ?? 0, (int) $parts[2], (int) $parts[3]];
        }

        $year += $year > 0 && $year < 100 ? 2000 : 0;

        return $year >= 2000 && $year < 2100 && checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }

    /**
     * Suggest a name for the account from its number in the file, showing
     * the last four digits only.
     *
     * @param  array<int, list<string>>  $rows  The first rows by line number
     */
    public static function accountLabel(array $rows): ?string
    {
        foreach ($rows as $line => $cells) {
            foreach (self::names($cells) as $index => $name) {
                if (preg_match('/^(account|acct) (number|no|num)\b/', $name) !== 1) {
                    continue;
                }

                foreach ($rows as $below => $values) {
                    $digits = (string) preg_replace('/\D/', '', $values[$index] ?? '');

                    if ($below > $line && strlen($digits) >= 4) {
                        return 'Account ****'.substr($digits, -4);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Column names in lower case letters, without a byte order mark or signs.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private static function names(array $cells): array
    {
        return array_map(fn (string $cell): string => trim((string) preg_replace('/[^a-z]+/', ' ', strtolower($cell))), $cells);
    }

    /**
     * @param  list<string>  $cells
     * @param  array<int, list<string>>  $below  The rows under these column names
     * @return array<string, int|null>
     */
    private static function matchColumns(array $cells, array $below): array
    {
        $names = self::names($cells);
        $columns = array_fill_keys(self::FIELDS, null);
        $taken = [];

        // First, so that "Credit/debit indicator" is not taken for the debit
        // column. Only a column that really holds those words counts.
        foreach ($names as $index => $name) {
            $isNamed = array_filter(self::INDICATOR_HINTS, fn (string $hint) => str_contains($name, $hint)) !== [];
            $words = array_filter(array_map(fn (array $row) => strtolower($row[$index] ?? ''), $below), fn (string $word) => $word !== '');

            if ($isNamed && $words !== [] && array_diff($words, array_keys(self::SIDES)) === []) {
                $columns['indicator'] = $index;
                $taken[$index] = true;

                break;
            }
        }

        foreach (self::HINTS as $field => $hints) {
            foreach ($hints as $hint) {
                foreach ($names as $index => $name) {
                    // Long names are a sentence of the bank, not a column name.
                    if (! isset($taken[$index]) && strlen($name) <= 40 && str_contains($name, $hint)) {
                        $columns[$field] = $index;
                        $taken[$index] = true;

                        continue 3;
                    }
                }
            }
        }

        // "DR" and "CR" are too short to look for inside other words.
        foreach (['debit' => 'dr', 'credit' => 'cr'] as $field => $short) {
            $index = array_search($short, $names, true);

            if ($columns[$field] === null && is_int($index) && ! isset($taken[$index])) {
                $columns[$field] = $index;
            }
        }

        return $columns;
    }

    /**
     * Day first shows when the first number of a date is over 12.
     *
     * @param  array<int, list<string>>  $rows
     */
    private static function guessDateOrder(array $rows, int $headerRow, ?int $column): string
    {
        foreach ($rows as $line => $cells) {
            if ($line > $headerRow && $column !== null
                && preg_match('/^(\d{1,2})[-\/.]\d{1,2}[-\/.]\d{2,4}/', $cells[$column] ?? '', $parts) === 1
                && (int) $parts[1] > 12) {
                return 'dmy';
            }
        }

        return 'mdy';
    }

    /**
     * @param  list<string>  $cells
     */
    private function cell(array $cells, string $field): string
    {
        $column = $this->columns[$field] ?? null;

        return $column === null ? '' : ($cells[$column] ?? '');
    }

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function absolute(string $amount): string
    {
        return bccomp($amount, '0', 2) < 0 ? bcmul($amount, '-1', 2) : $amount;
    }
}
