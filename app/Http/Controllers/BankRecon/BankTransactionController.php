<?php

namespace App\Http\Controllers\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\BankRecon\TransactionUpdateRequest;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\BankTransactionEvent;
use App\Models\Company;
use App\Support\BankRecon\StatementMapping;
use App\Support\PayPeriods;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The working list: find a bank transaction by reference or amount, mark it
 * and note who it was from.
 */
class BankTransactionController extends Controller
{
    use ListsRecords;

    private const int ROWS = 50;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $filters = $this->transactionFilters($request);

        $amount = self::amount((string) $filters['search']);
        $query = $this->matching($company, $filters)
            ->when($filters['status'] !== null, fn ($query) => $query->where('status', $filters['status']))
            // Digits can be an amount or part of a reference. The amounts come first.
            ->when($amount !== null, fn ($query) => $query->orderByRaw('case when debit = ? or credit = ? then 0 else 1 end', [$amount, $amount]))
            ->with('duplicateOf')->withExists('repeats')
            // Both downwards, so that the index on the date can be used.
            ->orderByDesc('transaction_date')->orderByDesc('id');
        $transactions = $query->paginate(self::ROWS)->withQueryString();

        // The last row of the last page may have left the filter.
        if ($transactions->currentPage() > $transactions->lastPage()) {
            $transactions = $query->paginate(self::ROWS, page: $transactions->lastPage())->withQueryString();
        }

        return Inertia::render('bank-recon/index', [
            'transactions' => $transactions->through(fn (BankTransaction $transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date,
                'account' => $transaction->account_label,
                'reference' => $transaction->reference,
                'description' => $transaction->description,
                'counterparty' => $transaction->counterparty,
                'is_from_pdf' => $transaction->source === 'pdf',
                'debit' => $transaction->debit,
                'credit' => $transaction->credit,
                'balance' => $transaction->balance,
                'status' => $transaction->status->value,
                'remarks' => $transaction->remarks,
                'changed_by' => $transaction->status_changed_by_name,
                'changed_at' => self::changedAt($transaction),
                'duplicate_of' => $transaction->duplicateOf === null ? null : self::earlier($transaction->duplicateOf),
                'is_repeated' => (bool) $transaction->repeats_exists,
            ]),
            'summary' => $this->summary($company, $filters),
            'flaggedCount' => $this->matching($company, [...$filters, 'flagged' => null])->whereNotNull('duplicate_of_id')->count(),
            'statement' => $this->statement($company, $filters['statement']),
            'hasTransactions' => $company->hasMany(BankTransaction::class)->exists(),
            'accounts' => $company->hasMany(BankStatement::class)->distinct()->orderBy('account_label')->pluck('account_label')
                ->map(fn (string $account) => ['value' => $account, 'label' => $account])->values(),
            'statements' => $company->hasMany(BankStatement::class)->latest('id')->limit(200)->get()
                ->map(fn (BankStatement $statement) => [
                    'value' => (string) $statement->id,
                    'label' => "{$statement->account_label}, {$statement->period_start} to {$statement->period_end}",
                ]),
            'statuses' => BankTransactionStatus::options(),
            'filters' => [...$filters, 'sort' => 'transaction_date', 'direction' => 'desc'],
        ]);
    }

    /**
     * What the Duplicate reference flag shows about the earlier line.
     *
     * @return array<string, mixed>
     */
    private static function earlier(BankTransaction $line): array
    {
        return [
            'id' => $line->id,
            'date' => $line->transaction_date,
            'account' => $line->account_label,
            'reference' => $line->reference,
            'debit' => $line->debit,
            'credit' => $line->credit,
            'status' => $line->status->value,
            'remarks' => $line->remarks,
            'changed_by' => $line->status_changed_by_name,
            'changed_at' => self::changedAt($line),
        ];
    }

    private static function changedAt(BankTransaction $line): ?string
    {
        return $line->status_changed_at?->timezone(PayPeriods::TIMEZONE)->format('j M Y, g:i A');
    }

    /**
     * The result of the upload, shown above the list of one statement.
     *
     * @return array<string, mixed>|null
     */
    private function statement(Company $company, ?string $id): ?array
    {
        $statement = $id === null ? null : $company->hasMany(BankStatement::class)->find((int) $id);

        return $statement === null ? null : [
            'id' => $statement->id,
            'account' => $statement->account_label,
            'period_start' => $statement->period_start,
            'period_end' => $statement->period_end,
            'is_pdf' => $statement->source === 'pdf',
            'added' => $statement->row_count,
            'matched' => $statement->matched_count,
            'skipped' => $statement->skipped_count,
            'skipped_marked' => $statement->skipped_marked_count,
            'flagged' => $statement->transactions()->whereNotNull('duplicate_of_id')->count(),
        ];
    }

    /**
     * Change the status or the remarks of one line, from its row.
     */
    public function update(TransactionUpdateRequest $request, BankTransaction $bankTransaction): RedirectResponse
    {
        $input = $request->validated();
        $user = $request->user();
        $old = ['status' => $bankTransaction->status, 'remarks' => $bankTransaction->remarks];

        if (array_key_exists('remarks', $input)) {
            $remarks = trim((string) $input['remarks']);
            $bankTransaction->remarks = $remarks === '' ? null : $remarks;
        }

        if (isset($input['status']) && $bankTransaction->status->value !== $input['status']) {
            $bankTransaction->fill([
                'status' => $input['status'],
                'status_changed_by' => $request->user()->id,
                'status_changed_by_name' => $request->user()->name,
                'status_changed_at' => now(),
            ]);
        }

        // The change and its entry in the history are saved together.
        DB::transaction(function () use ($bankTransaction, $old, $user): void {
            $bankTransaction->save();

            if ($bankTransaction->status !== $old['status']) {
                BankTransactionEvent::record(
                    $bankTransaction, 'status', "Status changed from {$old['status']->label()} to {$bankTransaction->status->label()}.", $user,
                );
            }

            if ($bankTransaction->remarks !== $old['remarks']) {
                BankTransactionEvent::record($bankTransaction, 'remarks', match (true) {
                    $old['remarks'] === null => "Remarks set to \"{$bankTransaction->remarks}\".",
                    $bankTransaction->remarks === null => "Remarks cleared. They were \"{$old['remarks']}\".",
                    default => "Remarks changed from \"{$old['remarks']}\" to \"{$bankTransaction->remarks}\".",
                }, $user);
            }
        });

        return back();
    }

    /**
     * Everything that happened to one line, newest first.
     */
    public function history(BankTransaction $bankTransaction): JsonResponse
    {
        return response()->json($bankTransaction->events()->latest('id')->limit(200)->get()->map(fn (BankTransactionEvent $event) => [
            'id' => $event->id,
            'event' => $event->event,
            'description' => $event->description,
            'user' => $event->user_name,
            'at' => $event->created_at->timezone(PayPeriods::TIMEZONE)->format('j M Y, g:i A'),
        ]));
    }

    /**
     * @return array{search: string|null, status: string|null, flagged: string|null, account: string|null, statement: string|null, from: string|null, to: string|null}
     */
    private function transactionFilters(Request $request): array
    {
        $statement = $this->filter($request, 'statement');
        $date = function (string $key) use ($request): ?string {
            $value = $this->filter($request, $key);

            return Validator::make(['date' => $value], ['date' => 'required|date_format:Y-m-d'])->passes() ? $value : null;
        };

        return [
            'search' => $this->filter($request, 'search'),
            'status' => BankTransactionStatus::tryFrom((string) $this->filter($request, 'status'))?->value,
            'flagged' => $this->filter($request, 'flagged') === '1' ? '1' : null,
            'account' => $this->filter($request, 'account'),
            'statement' => ctype_digit((string) $statement) ? $statement : null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * The lines of the company that match everything but the status.
     *
     * @param  array{search: string|null, status: string|null, flagged: string|null, account: string|null, statement: string|null, from: string|null, to: string|null}  $filters
     * @return HasMany<BankTransaction, Company>
     */
    private function matching(Company $company, array $filters): HasMany
    {
        $query = $company->hasMany(BankTransaction::class)
            ->when($filters['flagged'] !== null, fn ($query) => $query->whereNotNull('duplicate_of_id'))
            ->when($filters['account'] !== null, fn ($query) => $query->where('account_label', $filters['account']))
            ->when($filters['statement'] !== null, fn ($query) => $query->where('bank_statement_id', (int) $filters['statement']))
            ->when($filters['from'] !== null, fn ($query) => $query->where('transaction_date', '>=', $filters['from']))
            ->when($filters['to'] !== null, fn ($query) => $query->where('transaction_date', '<=', $filters['to']));

        $search = $filters['search'];
        $amount = $search === null ? null : self::amount($search);

        $isDigits = $search !== null && ctype_digit($search);

        if ($search === null || ($amount === null && ! $isDigits)) {
            return $this->search($query, $search, ['reference', 'description', 'counterparty', 'remarks']);
        }

        // Typed with a comma or centavos it can only be an amount. Plain
        // digits can also be part of a reference number, anywhere in it.
        return $query->where(fn ($query) => $query
            ->when($amount !== null, fn ($query) => $query->where('debit', $amount)->orWhere('credit', $amount))
            ->when($isDigits, fn ($query) => $query->orWhereRaw("reference like ? escape '!'", ['%'.self::withoutLeadingZeros($search).'%'])));
    }

    /**
     * A receipt may show more zeros before the number than the bank's
     * reference has, so they are not part of what is looked for.
     */
    private static function withoutLeadingZeros(string $digits): string
    {
        $short = ltrim($digits, '0');

        return strlen($short) >= 4 ? $short : $digits;
    }

    /**
     * Read a search for an amount: 1500, 1,500 or 1500.00, with or without ₱.
     *
     * @return numeric-string|null
     */
    private static function amount(string $search): ?string
    {
        return preg_match('/^₱?\s*(\d{1,3}(,\d{3})+|\d{1,13})(\.\d{0,2})?$/u', $search) === 1
            ? StatementMapping::money($search)
            : null;
    }

    /**
     * Count and add up the matching lines by status. The status filter is
     * left out, so the three always show side by side.
     *
     * @param  array{search: string|null, status: string|null, flagged: string|null, account: string|null, statement: string|null, from: string|null, to: string|null}  $filters
     * @return list<array{status: string, label: string, count: int, debit: string, credit: string}>
     */
    private function summary(Company $company, array $filters): array
    {
        $totals = $this->matching($company, $filters)->toBase()
            ->selectRaw('status, count(*) as line_count, sum(debit) as debit_total, sum(credit) as credit_total')
            ->groupBy('status')->get()->keyBy('status');

        return array_map(fn (BankTransactionStatus $status) => [
            'status' => $status->value,
            'label' => $status->label(),
            'count' => (int) ($totals[$status->value]->line_count ?? 0),
            'debit' => number_format((float) ($totals[$status->value]->debit_total ?? 0), 2, '.', ''),
            'credit' => number_format((float) ($totals[$status->value]->credit_total ?? 0), 2, '.', ''),
        ], BankTransactionStatus::cases());
    }
}
