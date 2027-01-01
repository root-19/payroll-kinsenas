<?php

namespace App\Support\BankRecon;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\BankTransactionStatus;
use App\Models\BankImportPreset;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\BankTransactionEvent;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Saves the transactions of a statement file, all or none.
 */
final class StatementImport
{
    /**
     * Lines saved with one query. Each carries its row of the file, and the
     * database takes about 1 MB per query.
     */
    private const int CHUNK = 100;

    private const string PDF = 'pdf';

    /**
     * The lines already imported for the account, by date. Each one can
     * stand for one row of the file only.
     *
     * @var array<string, list<array{id: int, key: string|null, description: string, debit: string, credit: string, source: string|null, status: string, taken: bool}>>
     */
    private array $held = [];

    private function __construct(
        private readonly Company $company,
        private readonly User $user,
        private readonly string $accountLabel,
        private readonly string $source,
        private readonly string $fileName,
    ) {}

    /**
     * A row that the account already has is the same bank line uploaded
     * again: it is skipped, and the line keeps its status and remarks. A new
     * line whose reference number is already in the company, in any account,
     * is saved and flagged as a duplicate reference. The column setup is kept
     * for the next file of the account.
     *
     * A PDF has no reference numbers, so a row of a PDF and a row of a CSV are
     * the same line when the date and amount are equal and the reference ends
     * the same way or, without one, the description is equal. When the CSV
     * comes second, it gives its reference number to the line of the PDF.
     *
     * @param  string  $source  csv, xlsx or pdf
     * @return array{statement: BankStatement|null, imported: int, duplicates: int, marked: int, matched: int, flagged: int, unread: int} The statement is null when nothing was new; marked are the skipped lines that are already Used or Done; matched are the lines of a PDF that got their reference
     *
     * @throws StatementFileException
     */
    public static function run(
        Company $company,
        User $user,
        string $contents,
        string $source,
        string $accountLabel,
        string $fileName,
        StatementMapping $mapping,
    ): array {
        return DB::transaction(fn (): array => (new self($company, $user, $accountLabel, $source, $fileName))->save($contents, $mapping));
    }

    /**
     * @return array{statement: BankStatement|null, imported: int, duplicates: int, marked: int, matched: int, flagged: int, unread: int}
     */
    private function save(string $contents, StatementMapping $mapping): array
    {
        $statement = new BankStatement([
            'account_label' => $this->accountLabel,
            'original_filename' => $this->fileName,
            'source' => $this->source,
            'uploaded_by' => $this->user->id,
            'uploaded_by_name' => $this->user->name,
        ]);
        $statement->company()->associate($this->company)->save();

        $headers = [];
        $batch = [];
        $now = now();
        [$imported, $duplicates, $marked, $matched, $flagged, $unread, $first, $last] = [0, 0, 0, 0, 0, 0, null, null];

        foreach (StatementFile::rows($contents, $this->source) as $line => $cells) {
            if ($line <= $mapping->headerRow) {
                $headers = $line === $mapping->headerRow ? $cells : $headers;

                continue;
            }

            try {
                $row = $mapping->parse($cells);
            } catch (StatementFileException $exception) {
                throw new StatementFileException("Nothing was imported. Row {$line}: ".$exception->getMessage());
            }

            if ($row === null) {
                // Every row of a PDF was already checked when it was read.
                $unread++;

                continue;
            }

            $held = $this->takeHeld($row);

            if ($held !== null && $held['fill']) {
                $flagged += $this->fillReference($held['id'], $row);
                $matched++;

                continue;
            }

            if ($held !== null) {
                $duplicates++;
                $marked += $held['status'] === BankTransactionStatus::Open->value ? 0 : 1;

                continue;
            }

            $first = min($first ?? $row['date'], $row['date']);
            $last = max($last ?? $row['date'], $row['date']);
            $imported++;
            $batch[] = [
                'company_id' => $this->company->id,
                'bank_statement_id' => $statement->id,
                'account_label' => $this->accountLabel,
                'source' => $this->source,
                'transaction_date' => $row['date'],
                'reference' => $row['reference'],
                'reference_key' => BankTransaction::referenceKey($row['reference']),
                'reference_match' => BankTransaction::matchKey($row['reference']),
                'description' => $row['description'],
                'description_match' => BankTransaction::descriptionKey($row['description']),
                'counterparty' => $row['counterparty'],
                'debit' => $row['debit'],
                'credit' => $row['credit'],
                'balance' => $row['balance'],
                'status' => BankTransactionStatus::Open->value,
                'duplicate_of_id' => null,
                'raw' => json_encode(self::raw($headers, $cells), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) === self::CHUNK) {
                $flagged += $this->insert($batch);
                $batch = [];
            }
        }

        if ($imported + $duplicates + $matched === 0) {
            throw new StatementFileException('No transactions could be read with this setup. Check the row of the column names, the date column and the amount columns.');
        }

        $flagged += $this->insert($batch);

        // The fixed layout of a PDF is not a setup of the user.
        if ($this->source !== self::PDF) {
            $this->company->hasMany(BankImportPreset::class)->updateOrCreate(
                ['account_label' => $this->accountLabel],
                [
                    'header_row' => $mapping->headerRow, 'date_order' => $mapping->dateOrder, 'columns' => $mapping->columns,
                    // To tell a file with other columns apart later.
                    'headers' => StatementMapping::headerNames($headers),
                ],
            );
        }

        $result = [
            'imported' => $imported, 'duplicates' => $duplicates, 'marked' => $marked,
            'matched' => $matched, 'flagged' => $flagged, 'unread' => $unread,
        ];

        if ($imported === 0) {
            $statement->delete();

            return ['statement' => null, ...$result];
        }

        $statement->update([
            'period_start' => $first, 'period_end' => $last, 'row_count' => $imported,
            'skipped_count' => $duplicates, 'skipped_marked_count' => $marked, 'matched_count' => $matched,
        ]);
        $this->startHistory($statement);

        // Without the account: the log never holds bank details.
        Audit::record(AuditModule::BankRecon, AuditAction::Imported, 'Imported '.Audit::count($imported, 'bank transaction').' from a statement file.');

        return ['statement' => $statement, ...$result];
    }

    /**
     * Save a chunk of new lines. A line whose reference the company already
     * has points at the earliest line with it.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return int The number of lines flagged
     */
    private function insert(array $rows): int
    {
        $known = $this->earliest($rows);
        $flagged = 0;
        $ready = [];
        $repeats = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = $row['reference_key'];

            if ($key !== null && isset($known[$key])) {
                $row['duplicate_of_id'] = $known[$key];
                $flagged++;
            } elseif ($key !== null && isset($seen[$key])) {
                // The first line with this reference is in this same chunk
                // and has no id yet.
                $repeats[] = $row;

                continue;
            }

            if ($key !== null) {
                $seen[$key] = true;
            }

            $ready[] = $row;
        }

        if ($ready !== []) {
            BankTransaction::query()->insert($ready);
        }

        if ($repeats !== []) {
            $known = $this->earliest($repeats);

            foreach ($repeats as $index => $row) {
                $repeats[$index]['duplicate_of_id'] = $known[$row['reference_key']] ?? null;
                $flagged++;
            }

            BankTransaction::query()->insert($repeats);
        }

        return $flagged;
    }

    /**
     * Find the earliest line of the company for each reference, in any
     * account and statement, with one query.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<int|string, int> Line ids by reference key
     */
    private function earliest(array $rows): array
    {
        $keys = array_values(array_unique(array_filter(array_column($rows, 'reference_key'), is_string(...))));

        if ($keys === []) {
            return [];
        }

        return $this->company->hasMany(BankTransaction::class)->toBase()
            ->whereIn('reference_key', $keys)
            ->selectRaw('reference_key, min(id) as first_id')
            ->groupBy('reference_key')
            ->pluck('first_id', 'reference_key')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Find the held line that a row repeats, if there is one. Two equal rows
     * in one file are both real, so each held line stands for one row only.
     *
     * @param  array{date: string, reference: string|null, description: string|null, debit: numeric-string, credit: numeric-string}  $row
     * @return array{id: int, status: string, fill: bool}|null Fill is true when the row brings the reference that the line of a PDF lacks
     */
    private function takeHeld(array $row): ?array
    {
        $date = $row['date'];
        $this->held[$date] ??= $this->heldOn($date);

        $key = BankTransaction::referenceKey($row['reference']);
        $description = self::plain($row['description']);
        $isPdf = $this->source === self::PDF;

        // The same line from the same kind of file comes first; after that a
        // line that the other kind of file has told differently.
        $rules = [
            fn (array $line): bool => $key === null
                ? $line['key'] === null && $line['description'] === $description
                : $line['key'] === $key,
            fn (array $line): bool => $isPdf && $line['source'] !== self::PDF && ($key === null
                ? $line['description'] === $description
                : $line['key'] !== null && str_ends_with($line['key'], $key)),
            fn (array $line): bool => ! $isPdf && $line['source'] === self::PDF && ($line['key'] === null
                ? $line['description'] === $description
                : $key !== null && str_ends_with($key, $line['key'])),
        ];

        foreach ($rules as $rule => $matches) {
            foreach ($this->held[$date] as $index => $line) {
                if (! $line['taken'] && $line['debit'] === $row['debit'] && $line['credit'] === $row['credit'] && $matches($line)) {
                    $this->held[$date][$index]['taken'] = true;

                    return ['id' => $line['id'], 'status' => $line['status'], 'fill' => $rule === 2 && $key !== null];
                }
            }
        }

        return null;
    }

    /**
     * @return list<array{id: int, key: string|null, description: string, debit: string, credit: string, source: string|null, status: string, taken: bool}>
     */
    private function heldOn(string $date): array
    {
        $lines = $this->company->hasMany(BankTransaction::class)
            ->where('account_label', $this->accountLabel)
            ->where('transaction_date', $date)
            ->orderBy('id')
            ->get(['id', 'reference', 'description', 'debit', 'credit', 'source', 'status']);

        return array_values($lines->map(fn (BankTransaction $line) => [
            'id' => $line->id,
            'key' => BankTransaction::referenceKey($line->reference),
            'description' => self::plain($line->description),
            'debit' => $line->debit,
            'credit' => $line->credit,
            'source' => $line->source,
            'status' => $line->status->value,
            'taken' => false,
        ])->all());
    }

    /**
     * Give the line of a PDF the reference number that this file has for it.
     * Its status and remarks stay. Now that the reference is known, it is
     * checked like that of a new line: the later of two lines with the same
     * reference is flagged.
     *
     * @param  array{reference: string|null, counterparty: string|null}  $row
     * @return int The number of lines flagged
     */
    private function fillReference(int $id, array $row): int
    {
        $line = $this->company->hasMany(BankTransaction::class)->findOrFail($id);
        $line->forceFill([
            'reference' => $row['reference'],
            'reference_key' => BankTransaction::referenceKey($row['reference']),
            'reference_match' => BankTransaction::matchKey($row['reference']),
            'counterparty' => $row['counterparty'] ?? $line->counterparty,
            'source' => $this->source,
        ])->save();

        BankTransactionEvent::record(
            $line, 'reference_filled', "Reference number {$row['reference']} filled in from {$this->fileName}, uploaded later.", $this->user,
        );

        $same = $this->company->hasMany(BankTransaction::class)
            ->where('reference_key', $line->reference_key)->whereKeyNot($line->id)->orderBy('id')->get();
        $flagged = 0;

        foreach ($same as $other) {
            // The earliest of them is the one the others point at.
            [$first, $later] = $other->id < $line->id ? [$other, $line] : [$line, $other];

            if ($later->duplicate_of_id === null && $first->duplicate_of_id === null) {
                $later->forceFill(['duplicate_of_id' => $first->id])->save();
                BankTransactionEvent::record(
                    $later, 'flagged',
                    'Flagged as Duplicate reference: the line of '.substr($first->transaction_date, 0, 10)." in {$first->account_label} already has this reference number.",
                    $this->user,
                );
                $flagged++;
            }
        }

        return $flagged;
    }

    /**
     * Start the history of every new line: where it came from and, when it
     * was flagged, which earlier line has its reference number.
     */
    private function startHistory(BankStatement $statement): void
    {
        $lines = DB::table('bank_transactions as line')
            ->leftJoin('bank_transactions as earlier', 'earlier.id', '=', 'line.duplicate_of_id')
            ->where('line.bank_statement_id', $statement->id)
            ->orderBy('line.id')
            ->get(['line.id', 'earlier.transaction_date as earlier_date', 'earlier.account_label as earlier_account']);

        $events = [];
        $entry = fn (int $id, string $event, string $description): array => [
            'company_id' => $this->company->id,
            'bank_transaction_id' => $id,
            'event' => $event,
            'description' => $description,
            'user_id' => $this->user->id,
            'user_name' => $this->user->name,
            'created_at' => now(),
        ];

        foreach ($lines as $line) {
            $events[] = $entry((int) $line->id, 'imported', "Imported from {$this->fileName}.");

            if ($line->earlier_date !== null) {
                $events[] = $entry(
                    (int) $line->id, 'flagged',
                    'Flagged as Duplicate reference: the line of '.substr((string) $line->earlier_date, 0, 10)." in {$line->earlier_account} already has this reference number.",
                );
            }
        }

        foreach (array_chunk($events, 200) as $chunk) {
            BankTransactionEvent::query()->insert($chunk);
        }
    }

    /**
     * Text without spaces and capitals: a PDF breaks lines where a CSV has none.
     */
    private static function plain(?string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', (string) $text));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $cells
     * @return array<string, string>
     */
    private static function raw(array $headers, array $cells): array
    {
        $raw = [];

        foreach ($cells as $index => $cell) {
            $name = ($headers[$index] ?? '') === '' ? 'Column '.($index + 1) : $headers[$index];
            $raw[isset($raw[$name]) ? $name.' ('.($index + 1).')' : $name] = $cell;
        }

        return $raw;
    }
}
