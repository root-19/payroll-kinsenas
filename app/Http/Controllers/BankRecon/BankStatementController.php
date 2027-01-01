<?php

namespace App\Http\Controllers\BankRecon;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\BankRecon\StatementMappingRequest;
use App\Http\Requests\BankRecon\StatementUploadRequest;
use App\Models\BankImportPreset;
use App\Models\BankReceipt;
use App\Models\BankStatement;
use App\Models\Company;
use App\Support\Audit\Audit;
use App\Support\BankRecon\PdfStatement;
use App\Support\BankRecon\StatementFile;
use App\Support\BankRecon\StatementFileException;
use App\Support\BankRecon\StatementImport;
use App\Support\BankRecon\StatementMapping;
use App\Support\PayPeriods;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload, choose the columns, then import. Between the steps the file is kept
 * encrypted and is deleted once it is imported, cancelled or an hour old.
 */
class BankStatementController extends Controller
{
    use ShowsToasts;

    private const string SESSION_KEY = 'bank_statement_upload';

    private const string FOLDER = 'bank-statement-uploads';

    public function index(Request $request): Response
    {
        $this->deleteOldFiles();
        $company = $request->user()->company ?? abort(403);
        $upload = $this->upload($request, $company);

        return Inertia::render('bank-recon/statements', [
            'upload' => $upload === null ? null : $this->preview($company, $upload),
            'accounts' => $this->accounts($company),
            'statements' => $company->hasMany(BankStatement::class)->latest('id')->limit(200)
                ->withCount(['transactions as flagged_count' => fn ($query) => $query->whereNotNull('duplicate_of_id')])->get()
                ->map(fn (BankStatement $statement) => [
                    'id' => $statement->id,
                    'account' => $statement->account_label,
                    'file' => $statement->original_filename,
                    'period_start' => $statement->period_start,
                    'period_end' => $statement->period_end,
                    'type' => $statement->source === null ? null : strtoupper($statement->source),
                    'rows' => $statement->row_count,
                    'skipped' => $statement->skipped_count,
                    'flagged' => (int) $statement->getAttribute('flagged_count'),
                    'uploaded_by' => $statement->uploaded_by_name,
                    'uploaded_on' => $statement->created_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
                    'uploaded_at' => $statement->created_at?->timezone(PayPeriods::TIMEZONE)->format('g:i A'),
                ]),
            'maxRows' => StatementFile::MAX_ROWS,
        ]);
    }

    public function store(StatementUploadRequest $request): RedirectResponse
    {
        $this->forget($request);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $contents = (string) $file->getContent();

        try {
            $rows = iterator_to_array(StatementFile::rows($contents, $extension, StatementMapping::HEADER_ROWS));
        } catch (StatementFileException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'This file is empty. Transactions are read from the first sheet.']);
        }

        // Only the last four digits of the account number get into the name.
        $label = Str::squish($request->string('account_label')->toString());
        $label = $label === '' ? StatementMapping::accountLabel($rows) : $label;

        if ($label === null) {
            throw ValidationException::withMessages(['account_label' => 'Enter the bank account this statement is for. This file does not name it.']);
        }

        // The name is only shown; the file is stored under a random one.
        $name = (string) preg_replace('/[^\pL\pN ._()\-]+/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName())));
        $path = self::FOLDER.'/'.Str::random(40);
        $this->disk()->put($path, Crypt::encryptString($contents));

        // "bdo savings" is the account that was saved as "BDO Savings".
        $known = array_filter($this->accounts($request->company()), fn (string $account) => mb_strtolower($account) === mb_strtolower($label));

        $request->session()->put(self::SESSION_KEY, [
            'path' => $path,
            'extension' => $extension,
            'name' => Str::limit($name === '' ? 'statement.'.$extension : $name, 140, ''),
            'account_label' => array_values($known)[0] ?? $label,
            'company_id' => $request->company()->id,
        ]);

        return to_route('bank-recon.statements.index');
    }

    public function import(StatementMappingRequest $request): RedirectResponse
    {
        $company = $request->company();
        $upload = $this->upload($request, $company);

        if ($upload === null) {
            return $this->backWithToast(__('The uploaded file has expired. Upload it again.'), 'error');
        }

        try {
            $result = StatementImport::run(
                $company, $request->user(), $upload['contents'], $upload['extension'],
                // The layout of a PDF is fixed, so nothing of the form is used.
                $upload['account_label'], $upload['name'], $upload['extension'] === 'pdf' ? PdfStatement::mapping() : $request->mapping(),
            );
        } catch (StatementFileException $exception) {
            throw ValidationException::withMessages(['columns.date' => $exception->getMessage()]);
        }

        $this->forget($request);

        // Always the same three numbers: added, skipped and flagged.
        $skipped = $result['duplicates'].' skipped as already uploaded'
            .($result['duplicates'] === 0 ? '' : " ({$result['marked']} already Used or Done)").'.';
        $matched = $result['matched'] === 0 ? '' : " {$result['matched']} matched to lines already uploaded from a PDF; their reference numbers are filled in.";
        $unread = $result['unread'] === 0 ? '' : ' '.trans_choice(
            ':count row had no date or amount and was left out.|:count rows had no date or amount and were left out.', $result['unread'],
        );

        if ($result['statement'] === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Nothing new in this file. 0 lines added. '.$skipped.$matched]);

            return to_route('bank-recon.statements.index');
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice(':count line added.|:count lines added.', $result['imported'])
                ." {$skipped} {$result['flagged']} flagged as Duplicate reference.{$matched}{$unread}",
        ]);

        // The list of the statement repeats the numbers, with a link to the flagged lines.
        return to_route('bank-recon.index', ['statement' => $result['statement']->id]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forget($request);

        return to_route('bank-recon.statements.index');
    }

    /**
     * Delete a statement with its transactions, their statuses and remarks.
     */
    public function destroy(BankStatement $bankStatement): RedirectResponse
    {
        DB::transaction(function () use ($bankStatement): void {
            // One by one, so that each picture is deleted from the disk too,
            // once the transaction is through.
            BankReceipt::query()->whereIn('bank_transaction_id', $bankStatement->transactions()->select('id'))
                ->lazyById()->each(fn (BankReceipt $receipt) => $receipt->delete());
            $bankStatement->delete();

            Audit::record(
                AuditModule::BankRecon, AuditAction::Deleted,
                'Deleted a bank statement with '.Audit::count($bankStatement->row_count, 'transaction').'.',
            );
        });

        return $this->backWithToast('Statement deleted.');
    }

    /**
     * @return array{contents: string, extension: string, name: string, account_label: string}|null
     */
    private function upload(Request $request, Company $company): ?array
    {
        $upload = $request->session()->get(self::SESSION_KEY);

        if (! is_array($upload) || $upload['company_id'] !== $company->id) {
            return null;
        }

        try {
            $contents = $this->disk()->get($upload['path']);

            return $contents === null ? null : [
                'contents' => Crypt::decryptString($contents),
                'extension' => $upload['extension'],
                'name' => $upload['name'],
                'account_label' => $upload['account_label'],
            ];
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * The first rows of the file and the column setup to start from: the one
     * saved for the account, or else a guess from the column names.
     *
     * @param  array{contents: string, extension: string, name: string, account_label: string}  $upload
     * @return array<string, mixed>|null
     */
    private function preview(Company $company, array $upload): ?array
    {
        try {
            if ($upload['extension'] === 'pdf') {
                return $this->pdfPreview($upload);
            }

            $rows = iterator_to_array(StatementFile::rows($upload['contents'], $upload['extension'], StatementMapping::HEADER_ROWS));
        } catch (StatementFileException) {
            return null;
        }

        $columnCount = max([1, ...array_map(count(...), $rows)]);
        $preset = $company->hasMany(BankImportPreset::class)->where('account_label', $upload['account_label'])->first();
        $saved = $preset === null ? null : StatementMapping::fromPreset($preset);
        // An account can get a file with other columns; the setup saved for
        // the earlier file is then left aside, and replaced at the import.
        $isSaved = $saved !== null && $saved->goesWith($preset->headers, $rows);

        return [
            'kind' => 'columns',
            'file' => $upload['name'],
            'account' => $upload['account_label'],
            'rows' => array_map(
                fn (int $line, array $cells) => ['line' => $line, 'cells' => array_pad($cells, $columnCount, '')],
                array_keys($rows), $rows,
            ),
            'columnCount' => $columnCount,
            'mapping' => ($isSaved ? $saved : StatementMapping::guess($rows))->toArray(),
            'isSaved' => $isSaved,
            'hasOtherColumns' => $saved !== null && ! $isSaved,
        ];
    }

    /**
     * A PDF needs no column step: its rows are shown as they were read, with
     * their number and totals.
     *
     * @param  array{contents: string, extension: string, name: string, account_label: string}  $upload
     * @return array<string, mixed>
     */
    private function pdfPreview(array $upload): array
    {
        $mapping = PdfStatement::mapping();
        $lines = [];
        [$in, $out] = ['0.00', '0.00'];

        foreach (PdfStatement::rows($upload['contents']) as $line => $cells) {
            $row = $line === 1 ? null : $mapping->parse($cells);

            if ($row !== null) {
                $lines[] = Arr::only($row, ['date', 'counterparty', 'description', 'reference', 'debit', 'credit']);
                $in = bcadd($in, $row['credit'], 2);
                $out = bcadd($out, $row['debit'], 2);
            }
        }

        $dates = array_column($lines, 'date');

        return [
            'kind' => 'pdf',
            'file' => $upload['name'],
            'account' => $upload['account_label'],
            'lines' => $lines,
            'totalIn' => $in,
            'totalOut' => $out,
            'periodStart' => $dates === [] ? null : min($dates),
            'periodEnd' => $dates === [] ? null : max($dates),
            'withoutReference' => count(array_filter($lines, fn (array $line) => $line['reference'] === null)),
            'mapping' => $mapping->toArray(),
        ];
    }

    /**
     * Account names used before, for the suggestions of the upload form.
     *
     * @return list<string>
     */
    private function accounts(Company $company): array
    {
        return array_values($company->hasMany(BankImportPreset::class)->orderBy('account_label')->pluck('account_label')->all());
    }

    private function forget(Request $request): void
    {
        $upload = $request->session()->pull(self::SESSION_KEY);

        if (is_array($upload)) {
            $this->disk()->delete($upload['path']);
        }
    }

    private function deleteOldFiles(): void
    {
        foreach ($this->disk()->files(self::FOLDER) as $path) {
            if ($this->disk()->lastModified($path) < now()->subHour()->getTimestamp()) {
                $this->disk()->delete($path);
            }
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
