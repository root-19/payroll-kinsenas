<?php

namespace Tests\Feature\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Models\BankImportPreset;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\BankTransactionEvent;
use App\Models\User;
use App\Support\BankRecon\StatementMapping;
use DateTimeImmutable;
use Dompdf\Cpdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Company\CompanyTestCase;

class BankReconTest extends CompanyTestCase
{
    /** Date, reference, description, debit, credit and balance of the sample file. */
    private const array MAPPING = [
        'header_row' => 6,
        'date_order' => 'mdy',
        'columns' => [
            'date' => 0, 'reference' => 1, 'description' => 2, 'counterparty' => null, 'debit' => 3, 'credit' => 4,
            'amount' => null, 'indicator' => null, 'balance' => 5,
        ],
    ];

    /** The setup of the online banking export with one amount and a Credit or Debit column. */
    private const array EXPORT_MAPPING = [
        'header_row' => 1,
        'date_order' => 'mdy',
        'columns' => [
            'date' => 7, 'reference' => 10, 'description' => 14, 'counterparty' => 3, 'debit' => null, 'credit' => null,
            'amount' => 5, 'indicator' => 6, 'balance' => null,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private static function export(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/bank-export-indicator-sample.csv'));
    }

    /**
     * Make a PDF laid out like the Account Activities statement of online
     * banking: the same columns at the same places, text that wraps inside a
     * row, and a header and page number on every page. By default it holds
     * the transactions of the export fixture.
     *
     * @param  list<array{string, list<string>, list<string>, string}>|null  $rows  Date, counterparty lines, description lines, amount
     */
    private static function pdf(?array $rows = null, string $account = '009900123456', bool $withColumns = true): string
    {
        $rows ??= [
            ['Dec 31, 2026', ['INTEREST ', 'WITHHELD'], ['INTEREST WITHHELD'], '-PHP1.20'],
            ['Dec 31, 2026', ['INTEREST PAY ', 'SYS-GEN'], ['INTEREST PAY SYS-GEN'], 'PHP6.00'],
            ['Dec 29, 2026', ['Sent to ****7788'], ['PC-NDBMOB-20261229-', '00117788 DBFT'], '-PHP4,200.00'],
            ['Dec 29, 2026', ['Received from ', 'Other Bank'], ['IBTD 000045670123'], 'PHP1,000.00'],
            ['Dec 29, 2026', ['Received from ', 'Other Bank'], ['IBTD 000045670999'], 'PHP2,500.00'],
            ['Dec 28, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP1,500.00'],
            ['Dec 28, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP1,500.00'],
            ['Dec 27, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP3,200.00'],
            ['Dec 27, 2026', ['W/D FR SAV ', 'ATM/001234 DEMO ', 'BRANCH'], ['W/D FR SAV ATM/001234 DEMO BRANCH'], '-PHP5,000.00'],
            ['Dec 27, 2026', ['W/D FR SAV ', 'ATM/001234 DEMO ', 'BRANCH'], ['W/D FR SAV ATM/001234 DEMO BRANCH'], '-PHP5,000.00'],
        ];

        $pdf = new Cpdf([0, 0, 595, 842]);
        $pdf->selectFont(base_path('vendor/dompdf/dompdf/lib/fonts/Helvetica'));
        $page = 0;
        $top = function () use ($pdf, &$page, $account, $withColumns): float {
            $page++;
            $page > 1 && $pdf->newPage();
            $pdf->addText(274.1, 34, 9, 'Page ');
            $pdf->addText(298.2, 34, 9, (string) $page);
            $pdf->addText(72.6, 753.3, 9, $page === 1 ? "Account number: {$account}" : 'Account number');
            $page > 1 && $pdf->addText(148.9, 753.3, 9, $account);
            $pdf->addText(375.5, 719.1, 9, 'Available balance');
            $pdf->addText(447.5, 718, 9, 'PHP99,999.99');

            foreach ($withColumns ? ['Date' => 78.6, 'Counterparty' => 143.9, 'Description' => 224.9, 'Amount' => 485.1] : [] as $name => $x) {
                $pdf->addText($x, 690.9, 9, $name);
            }

            return 652.5;
        };
        $y = $top();

        foreach ($rows as $index => [$date, $counterparty, $description, $amount]) {
            // Six rows to a page, so that the file runs over two pages.
            $y = $index > 0 && $index % 6 === 0 ? $top() : $y;
            $pdf->addText(76.4, $y, 9, $date);

            foreach ($counterparty as $line => $text) {
                $pdf->addText(143.9, $y - 13.5 * $line, 9, $text);
            }

            foreach ($description as $line => $text) {
                $pdf->addText(224.9, $y - 13.5 * $line, 9, $text);
            }

            $pdf->addText(485.1 - 4.5 * strlen($amount) + 30, $y, 9, $amount);
            $y -= 53.3;
        }

        return (string) $pdf->output();
    }

    /**
     * What the history of a line says, newest first.
     *
     * @return list<string>
     */
    private function history(BankTransaction $line): array
    {
        return array_column($this->getJson(route('bank-recon.transactions.history', $line))->assertOk()->json(), 'description');
    }

    private static function sample(): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/bank-statement-sample.csv'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $contents, string $account = 'BDO Savings', string $name = 'statement.csv'): TestResponse
    {
        return $this->post(route('bank-recon.statements.store'), [
            'account_label' => $account,
            'file' => UploadedFile::fake()->createWithContent($name, $contents),
        ]);
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return TestResponse<Response>
     */
    private function import(string $contents = '', array $mapping = self::MAPPING, string $account = 'BDO Savings'): TestResponse
    {
        $this->upload($contents === '' ? self::sample() : $contents, $account)->assertRedirect(route('bank-recon.statements.index'));

        return $this->post(route('bank-recon.statements.import'), $mapping);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function total(array $query): int
    {
        $total = 0;
        $this->get(route('bank-recon.index', $query))->assertOk()
            ->assertInertia(function (Assert $page) use (&$total): void {
                $total = $page->toArray()['props']['transactions']['total'];
            });

        return $total;
    }

    public function test_an_upload_shows_the_first_rows_and_a_guessed_setup(): void
    {
        $this->upload(self::sample(), 'BDO Savings', '../../evil<script>.csv')->assertRedirect(route('bank-recon.statements.index'));

        $this->get(route('bank-recon.statements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('bank-recon/statements')
            ->where('upload.file', 'evilscript.csv')->where('upload.account', 'BDO Savings')->where('upload.isSaved', false)
            ->where('upload.columnCount', 6)
            ->where('upload.rows.0.cells.0', 'Sample Bank of the Philippines')
            ->where('upload.mapping', self::MAPPING));

        $this->assertSame(0, BankTransaction::query()->count());
    }

    public function test_importing_saves_the_lines_and_the_setup_of_the_account(): void
    {
        $response = $this->import();

        $statement = BankStatement::query()->sole();
        $response->assertRedirect(route('bank-recon.index', ['statement' => $statement->id]));
        $response->assertInertiaFlash('toast.message', '25 lines added. 0 skipped as already uploaded. 0 flagged as Duplicate reference. 2 rows had no date or amount and were left out.');

        $this->assertSame($this->company->id, $statement->company_id);
        $this->assertSame(['BDO Savings', 'statement.csv', 25, 0, '2026-12-01', '2026-12-15', $this->user->name], [
            $statement->account_label, $statement->original_filename, $statement->row_count, $statement->skipped_count,
            substr((string) $statement->period_start, 0, 10), substr((string) $statement->period_end, 0, 10), $statement->uploaded_by_name,
        ]);

        $line = BankTransaction::query()->where('reference', 'BP2026120400018')->sole();
        $this->assertSame(['8412.37', '0.00', '133448.13', BankTransactionStatus::Open], [$line->debit, $line->credit, $line->balance, $line->status]);
        $this->assertSame('2026-12-04', substr($line->transaction_date, 0, 10));
        $this->assertSame('BILLS PAYMENT MERALCO', $line->raw['Description']);
        $this->assertSame('8,412.37', $line->raw['Debit']);

        $preset = BankImportPreset::query()->sole();
        $this->assertSame(['BDO Savings', 6, 'mdy'], [$preset->account_label, $preset->header_row, $preset->date_order]);
        $this->assertEmpty(Storage::disk('local')->allFiles());

        // The next file of the account starts from the saved setup.
        $this->upload(self::sample(), 'bdo  savings');
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.account', 'BDO Savings')->where('upload.isSaved', true)->where('upload.mapping.header_row', 6)
            ->has('statements', 1)->where('statements.0.rows', 25)->where('accounts', ['BDO Savings']));
    }

    public function test_lines_of_an_overlapping_statement_are_skipped(): void
    {
        $this->import();
        $maya = BankTransaction::query()->where('reference', 'IB2026121500207')->sole();
        $this->patch(route('bank-recon.transactions.update', $maya), ['status' => 'used', 'remarks' => 'Juan dela Cruz']);

        $header = "Posting Date,Reference No.,Description,Debit,Credit,Running Balance\n";
        // Two old lines, one of them twice, and one new line.
        $overlap = $header
            ."12/15/2026,IB2026121500207,INSTAPAY TRANSFER FROM MAYA,,\"5,600.00\",\n"
            ."12/15/2026,IN2026121500001,INTEREST EARNED,,15.60,\n"
            ."12/15/2026,IN2026121500001,INTEREST EARNED,,15.60,\n"
            ."12/16/2026,IB2026121600001,INSTAPAY TRANSFER FROM GCASH,,700.00,\n";

        $this->import($overlap, [...self::MAPPING, 'header_row' => 1])
            ->assertInertiaFlash('toast.message', '2 lines added. 2 skipped as already uploaded (1 already Used or Done). 1 flagged as Duplicate reference.');
        $this->assertSame(27, BankTransaction::query()->count());
        // The skipped lines keep what was noted on them, and are not flagged.
        $this->assertSame([BankTransactionStatus::Used, 'Juan dela Cruz', null], [$maya->refresh()->status, $maya->remarks, $maya->duplicate_of_id]);
        $this->assertSame(1, BankTransaction::query()->where('reference', 'IB2026121500207')->count());
        $this->assertSame(2, BankStatement::query()->latest('id')->firstOrFail()->skipped_count);

        // The same file again holds nothing new, and leaves no empty statement.
        $this->import($overlap, [...self::MAPPING, 'header_row' => 1])->assertRedirect(route('bank-recon.statements.index'))
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 4 skipped as already uploaded (1 already Used or Done).');
        $this->assertSame(2, BankStatement::query()->count());

        // In another account they are new lines, but their references are known.
        $this->import($overlap, [...self::MAPPING, 'header_row' => 1], 'BPI Checking')
            ->assertInertiaFlash('toast.message', '4 lines added. 0 skipped as already uploaded. 4 flagged as Duplicate reference.');
        $this->assertSame(31, BankTransaction::query()->count());
    }

    public function test_a_reference_that_is_already_in_the_system_is_flagged(): void
    {
        $this->import();
        $first = BankTransaction::query()->where('reference', 'IB2026120100417')->sole();
        $this->travelTo('2027-01-02 02:00:00');
        $this->patch(route('bank-recon.transactions.update', $first), ['status' => 'done', 'remarks' => 'Juan dela Cruz']);

        $header = "Posting Date,Reference No.,Description,Debit,Credit,Running Balance\n";
        $this->import($header
            // An old reference on another date, in other letters.
            ."12/20/2026,ib2026120100417,INSTAPAY TRANSFER FROM GCASH,,\"1,500.00\",\n"
            // A new reference twice in this file, and a third time.
            ."12/20/2026,NEW-1,DEPOSIT,,100.00,\n"
            ."12/21/2026,NEW-1,DEPOSIT,,100.00,\n"
            ."12/22/2026, new-1 ,DEPOSIT,,250.00,\n"
            // No reference never flags.
            ."12/20/2026,,CASH DEPOSIT,,100.00,\n"
            ."12/20/2026,,CASH DEPOSIT,,100.00,\n"
            ."12/20/2026,NEW-2,DEPOSIT,,100.00,\n", [...self::MAPPING, 'header_row' => 1])
            ->assertInertiaFlash('toast.message', '7 lines added. 0 skipped as already uploaded. 3 flagged as Duplicate reference.');

        $statement = BankStatement::query()->latest('id')->firstOrFail();
        $lines = $statement->transactions()->orderBy('transaction_date')->orderBy('id')->get();
        $original = $lines->firstWhere('reference', 'NEW-1');
        $this->assertNotNull($original);
        $this->assertSame(
            [$first->id, null, null, null, null, $original->id, $original->id],
            [
                $lines->firstWhere('reference', 'ib2026120100417')?->duplicate_of_id,
                $original->duplicate_of_id,
                ...$lines->whereNull('reference')->pluck('duplicate_of_id')->all(),
                $lines->firstWhere('reference', 'NEW-2')?->duplicate_of_id,
                $lines->firstWhere('transaction_date', '2026-12-21')?->duplicate_of_id,
                $lines->firstWhere('transaction_date', '2026-12-22')?->duplicate_of_id,
            ],
        );

        // The flag shows the earlier line, and the earlier line shows that it was repeated.
        $this->get(route('bank-recon.index', ['search' => 'IB2026120100417']))->assertInertia(fn (Assert $page) => $page
            ->where('transactions.total', 2)
            ->where('transactions.data.0.duplicate_of.id', $first->id)->where('transactions.data.0.is_repeated', false)
            ->where('transactions.data.0.duplicate_of.date', '2026-12-01')->where('transactions.data.0.duplicate_of.credit', '1500.00')
            ->where('transactions.data.0.duplicate_of.status', 'done')->where('transactions.data.0.duplicate_of.remarks', 'Juan dela Cruz')
            ->where('transactions.data.0.duplicate_of.changed_by', $this->user->name)
            ->where('transactions.data.0.duplicate_of.changed_at', '2 Jan 2027, 10:00 AM')
            ->where('transactions.data.1.duplicate_of', null)->where('transactions.data.1.is_repeated', true)
            ->where('transactions.data.1.status', 'done')->where('transactions.data.1.remarks', 'Juan dela Cruz'));

        $this->assertSame(3, $this->total(['flagged' => '1']));
        $this->assertSame(0, $this->total(['flagged' => '1', 'statement' => (string) $first->bank_statement_id]));
        $this->get(route('bank-recon.index', ['statement' => (string) $statement->id, 'status' => 'done']))->assertInertia(fn (Assert $page) => $page
            ->where('flaggedCount', 3)
            ->where('statement', [
                'id' => $statement->id, 'account' => 'BDO Savings', 'period_start' => '2026-12-20', 'period_end' => '2026-12-22',
                'is_pdf' => false, 'added' => 7, 'matched' => 0, 'skipped' => 0, 'skipped_marked' => 0, 'flagged' => 3,
            ]));

        // Deleting the earlier statement takes the flag off the line that pointed at it.
        $this->delete(route('bank-recon.statements.destroy', $first->bank_statement_id));
        $this->assertSame(2, $this->total(['flagged' => '1']));

        // A statement whose own lines point at each other can be deleted too.
        $this->delete(route('bank-recon.statements.destroy', $statement))->assertRedirect();
        $this->assertSame(0, BankTransaction::query()->count());
    }

    public function test_an_export_with_one_amount_and_a_credit_or_debit_column_is_read(): void
    {
        $export = self::export();

        // The account is named after the last four digits of its number.
        $this->upload($export, '')->assertSessionHasNoErrors();
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.account', 'Account ****3456')
            ->where('upload.rows.0.cells.0', 'Account number(BBAN)')
            ->where('upload.mapping', self::EXPORT_MAPPING));
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)
            ->assertInertiaFlash('toast.message', '10 lines added. 0 skipped as already uploaded. 0 flagged as Duplicate reference.');

        $lines = BankTransaction::query()->get();
        $this->assertSame([10, 6, 4, 4, 0], [
            $lines->count(), $lines->where('debit', '0.00')->count(), $lines->where('credit', '0.00')->count(),
            $lines->whereNull('reference')->count(), $lines->whereNotNull('duplicate_of_id')->count(),
        ]);
        $this->assertStringNotContainsString('009900123456', (string) json_encode([BankStatement::query()->get(), BankImportPreset::query()->get()]));
        $sent = $lines->firstWhere('reference', '026300117788');
        $this->assertSame(['2026-12-29', '4200.00', '0.00', 'Sent to ****7788', 'Account ****3456'], [
            substr((string) $sent?->transaction_date, 0, 10), $sent?->debit, $sent?->credit, $sent?->counterparty, $sent?->account_label,
        ]);

        // The receipt of the buyer shows the last digits of a long reference,
        // with more or fewer zeros before them.
        foreach (['45670123', '000045670123', '0000000000045670123', 'xxxb000000045670123', 'IBTD 000045670123'] as $search) {
            $this->assertSame(1, $this->total(['search' => $search]), $search);
        }
        $this->assertSame(2, $this->total(['search' => '4567']));
        $this->assertSame(3, $this->total(['search' => 'received from bdo']));
        $this->assertSame(1, $this->total(['search' => '****7788']));

        // The same export again, and a wider one that overlaps it.
        $this->upload($export, '');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 10 skipped as already uploaded (0 already Used or Done).');
        $wider = $export.'009900123456,Kinsena Demo Trading SAVINGS Account,,Received from BDO Account,PHP,800.00,Credit,"Dec 26, 2026",General,Transaction,026300200004,PHP,,800.00,FT SA-SA DIGIFI POB DBFT,,'."\n";
        $this->upload($wider, '');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)
            ->assertInertiaFlash('toast.message', '1 line added. 10 skipped as already uploaded (0 already Used or Done). 0 flagged as Duplicate reference.');
        $this->assertSame([11, 0], [BankTransaction::query()->count(), BankTransaction::query()->whereNotNull('duplicate_of_id')->count()]);

        // A row that does not say Credit or Debit stops the import.
        $this->upload(str_replace('4200.00,Debit', '4200.00,Pending', $export), 'Other account');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)->assertSessionHasErrors([
            'columns.date' => 'Nothing was imported. Row 4: the credit or debit column says "Pending". It has to say Credit or Debit (CR or DR, C or D).',
        ]);
        $this->post(route('bank-recon.statements.import'), [...self::EXPORT_MAPPING, 'columns' => ['date' => 7, 'debit' => 5, 'indicator' => 6]])
            ->assertSessionHasErrors('columns.indicator');
        $this->assertSame(11, BankTransaction::query()->count());
    }

    public function test_a_setup_saved_for_other_columns_is_not_used(): void
    {
        // The account "bod" first got a file with six columns.
        $this->import(account: 'bod');
        $this->assertSame('posting date', BankImportPreset::query()->sole()->headers[0] ?? null);

        $this->upload(self::export(), 'bod')->assertSessionHasNoErrors();
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.isSaved', false)->where('upload.hasOtherColumns', true)
            ->where('upload.mapping', self::EXPORT_MAPPING));
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)
            ->assertInertiaFlash('toast.message', '10 lines added. 0 skipped as already uploaded. 0 flagged as Duplicate reference.');

        // The import replaced the setup, so the next export is recognised.
        $this->assertSame('book date', BankImportPreset::query()->sole()->headers[7] ?? null);
        $this->upload(self::export(), 'bod');
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.isSaved', true)->where('upload.hasOtherColumns', false)->where('upload.mapping', self::EXPORT_MAPPING));

        // A setup from before the column names were kept is used only when it reads the file.
        BankImportPreset::query()->update(['headers' => null]);
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page->where('upload.isSaved', true));
        $this->upload(self::sample(), 'bod');
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.isSaved', false)->where('upload.hasOtherColumns', true)->where('upload.mapping', self::MAPPING));
    }

    public function test_a_pdf_statement_is_read_without_a_column_step(): void
    {
        $this->upload(self::pdf(), '', 'Account Activities.pdf')->assertSessionHasNoErrors();
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.kind', 'pdf')->where('upload.account', 'Account ****3456')
            ->has('upload.lines', 10)->where('upload.totalIn', '9706.00')->where('upload.totalOut', '14201.20')
            ->where('upload.periodStart', '2026-12-27')->where('upload.periodEnd', '2026-12-31')->where('upload.withoutReference', 8)
            ->where('upload.lines.2', [
                'date' => '2026-12-29', 'counterparty' => 'Sent to ****7788', 'description' => 'PC-NDBMOB-20261229-00117788 DBFT',
                'reference' => null, 'debit' => '4200.00', 'credit' => '0.00',
            ])
            ->where('upload.lines.3.reference', '000045670123')->where('upload.lines.8.counterparty', 'W/D FR SAV ATM/001234 DEMO BRANCH'));

        // Whatever the form sends, the fixed layout of the PDF is used.
        $this->post(route('bank-recon.statements.import'), self::MAPPING)
            ->assertInertiaFlash('toast.message', '10 lines added. 0 skipped as already uploaded. 0 flagged as Duplicate reference.');

        $lines = BankTransaction::query()->get();
        $this->assertSame([10, 10, 2, 0, 0], [
            $lines->count(), $lines->where('source', 'pdf')->count(), $lines->whereNotNull('reference')->count(),
            $lines->whereNotNull('duplicate_of_id')->count(), BankImportPreset::query()->count(),
        ]);
        $this->assertSame(['pdf', 'Account ****3456'], [BankStatement::query()->sole()->source, BankStatement::query()->sole()->account_label]);
        $this->assertStringNotContainsString('009900123456', (string) json_encode($lines));
        $this->get(route('bank-recon.index', ['search' => '45670123']))->assertInertia(fn (Assert $page) => $page
            ->where('transactions.total', 1)->where('transactions.data.0.is_from_pdf', true)->where('statement', null));
        $this->get(route('bank-recon.index', ['statement' => (string) BankStatement::query()->sole()->id]))
            ->assertInertia(fn (Assert $page) => $page->where('statement.is_pdf', true)->where('statement.added', 10));

        // The same PDF again adds nothing.
        $this->upload(self::pdf(), '', 'again.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING)
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 10 skipped as already uploaded (0 already Used or Done).');
        $this->assertSame(10, BankTransaction::query()->count());
    }

    public function test_a_pdf_that_cannot_be_read_completely_is_refused(): void
    {
        $row = ['Dec 29, 2026', ['Received from ', 'Other Bank'], ['IBTD 000045670123'], 'PHP1,000.00'];

        foreach ([
            'not a pdf' => 'Date,Amount',
            'no text' => self::pdf([]),
            'other layout' => self::pdf([$row], withColumns: false),
            'no account' => self::pdf([$row], account: ''),
            'unclear amount' => self::pdf([$row, ['Dec 29, 2026', ['Sent to ****1'], ['FEE'], 'about PHP5']]),
            'unclear date' => self::pdf([$row, ['Yesterday', ['Sent to ****1'], ['FEE'], '-PHP5.00']]),
        ] as $case => $contents) {
            $this->upload($contents, 'BDO Savings', 'statement.pdf')->assertSessionHasErrors('file', $case);
            $this->assertStringContainsString('CSV', (string) session('errors')->first('file'), $case);
        }

        $this->assertEmpty(Storage::disk('local')->allFiles());
        $this->assertSame(0, BankTransaction::query()->count());
    }

    public function test_a_pdf_and_a_csv_of_the_same_days_make_one_set_of_lines(): void
    {
        // The PDF first. One of its lines is marked before the CSV comes.
        $this->upload(self::pdf(), '', 'activities.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING);
        $marked = BankTransaction::query()->where('description', 'PC-NDBMOB-20261229-00117788 DBFT')->sole();
        $this->patch(route('bank-recon.transactions.update', $marked), ['status' => 'used', 'remarks' => 'Supplier']);

        $this->upload(self::export(), '', 'export.csv');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)->assertInertiaFlash(
            'toast.message',
            'Nothing new in this file. 0 lines added. 4 skipped as already uploaded (0 already Used or Done).'
            .' 6 matched to lines already uploaded from a PDF; their reference numbers are filled in.',
        );

        $lines = BankTransaction::query()->get();
        $this->assertSame([10, 0, 4], [$lines->count(), $lines->whereNotNull('duplicate_of_id')->count(), $lines->whereNull('reference')->count()]);
        $this->assertEqualsCanonicalizing(
            ['026300117788', 'DEMOPHM2XXXB000000045670123', 'DEMOPHM2XXXB000000045670999', '026300200001', '026300200002', '026300200003'],
            $lines->pluck('reference')->filter()->values()->all(),
        );
        $marked->refresh();
        $this->assertSame(['026300117788', '026300117788', BankTransactionStatus::Used, 'Supplier', 'csv'], [
            $marked->reference, $marked->reference_key, $marked->status, $marked->remarks, $marked->source,
        ]);
        $this->assertSame('Reference number 026300117788 filled in from export.csv, uploaded later.', $this->history($marked)[0]);

        // A reference that a CSV fills in is checked like that of a new line.
        $this->assertNull($marked->duplicate_of_id);

        // Both files once more: everything is known now.
        $this->upload(self::export(), '');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING)
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 10 skipped as already uploaded (1 already Used or Done).');
        $this->upload(self::pdf(), '', 'activities.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING)
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 10 skipped as already uploaded (1 already Used or Done).');

        // The other way round, in another account: the CSV first.
        $this->upload(self::export(), 'Second account');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING);
        $this->upload(self::pdf(), 'Second account', 'activities.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING)
            ->assertInertiaFlash('toast.message', 'Nothing new in this file. 0 lines added. 10 skipped as already uploaded (0 already Used or Done).');
        $this->assertSame(10, BankTransaction::query()->where('account_label', 'Second account')->count());

        // A PDF with one more transfer than the CSV had: only that one is added.
        $more = [
            ['Dec 28, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP1,500.00'],
            ['Dec 28, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP1,500.00'],
            ['Dec 28, 2026', ['Received from BDO ', 'Account'], ['FT SA-SA DIGIFI POB DBFT'], 'PHP1,500.00'],
        ];
        $this->upload(self::pdf($more), 'Second account', 'more.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING)
            ->assertInertiaFlash('toast.message', '1 line added. 2 skipped as already uploaded (0 already Used or Done). 0 flagged as Duplicate reference.');
    }

    public function test_a_reference_filled_in_from_a_csv_is_checked_for_a_duplicate(): void
    {
        // Another account already has a line with the reference that the PDF does not print.
        $header = "Posting Date,Reference No.,Description,Debit,Credit,Running Balance\n";
        $this->import($header."12/20/2026,026300117788,TRANSFER,,900.00,\n", [...self::MAPPING, 'header_row' => 1], 'Other bank');
        $earlier = BankTransaction::query()->sole();

        $this->upload(self::pdf(), '', 'activities.pdf');
        $this->post(route('bank-recon.statements.import'), self::MAPPING);
        $this->assertSame(0, BankTransaction::query()->whereNotNull('duplicate_of_id')->count());

        $this->upload(self::export(), '', 'export.csv');
        $this->post(route('bank-recon.statements.import'), self::EXPORT_MAPPING);

        $filled = BankTransaction::query()->where('reference', '026300117788')->where('account_label', 'Account ****3456')->sole();
        $this->assertSame([$earlier->id, 1], [$filled->duplicate_of_id, BankTransaction::query()->whereNotNull('duplicate_of_id')->count()]);
        $this->assertSame([
            'Flagged as Duplicate reference: the line of 2026-12-20 in Other bank already has this reference number.',
            'Reference number 026300117788 filled in from export.csv, uploaded later.',
        ], array_slice($this->history($filled), 0, 2));
    }

    public function test_a_later_upload_keeps_what_was_marked_and_flags_a_known_reference(): void
    {
        // The afternoon: a CSV is uploaded and two lines are marked.
        $this->travelTo('2027-01-02 06:00:00');
        $this->import();
        $gcash = BankTransaction::query()->where('reference', 'IB2026121500207')->sole();
        $this->patch(route('bank-recon.transactions.update', $gcash), ['status' => 'used']);
        $this->travelTo('2027-01-02 06:05:00');
        $this->patch(route('bank-recon.transactions.update', $gcash), ['remarks' => 'Juan dela Cruz']);
        $this->patch(route('bank-recon.transactions.update', $gcash), ['remarks' => 'Juan dela Cruz, order 14']);

        // Later: a CSV that overlaps it, with new lines. One new line comes
        // with the reference of the marked line, on another date and amount.
        $this->travelTo('2027-01-02 10:00:00');
        $header = "Posting Date,Reference No.,Description,Debit,Credit,Running Balance\n";
        $this->import($header
            ."12/15/2026,IB2026121500207,INSTAPAY TRANSFER FROM MAYA,,\"5,600.00\",\n"
            ."12/15/2026,IN2026121500001,INTEREST EARNED,,15.60,\n"
            ."12/16/2026,IB2026121600001,INSTAPAY TRANSFER FROM GCASH,,700.00,\n"
            ."12/16/2026,IB2026121600002,INSTAPAY TRANSFER FROM BPI,,\"1,250.00\",\n"
            ."12/17/2026,IB2026121500207,INSTAPAY TRANSFER FROM MAYA,,\"9,999.00\",\n", [...self::MAPPING, 'header_row' => 1])
            ->assertInertiaFlash('toast.message', '3 lines added. 2 skipped as already uploaded (1 already Used or Done). 1 flagged as Duplicate reference.');

        // The overlapping line was not added again and kept everything.
        $this->assertSame(1, BankTransaction::query()->where('reference', 'IB2026121500207')->where('transaction_date', '2026-12-15')->count());
        $gcash->refresh();
        $this->assertSame([BankTransactionStatus::Used, 'Juan dela Cruz, order 14'], [$gcash->status, $gcash->remarks]);
        $this->assertSame([
            'Remarks changed from "Juan dela Cruz" to "Juan dela Cruz, order 14".',
            'Remarks set to "Juan dela Cruz".',
            'Status changed from Open to Used.',
            'Imported from statement.csv.',
        ], $this->history($gcash));
        $this->getJson(route('bank-recon.transactions.history', $gcash))
            ->assertJsonPath('0.user', $this->user->name)->assertJsonPath('0.at', '2 Jan 2027, 2:05 PM')->assertJsonPath('3.at', '2 Jan 2027, 2:00 PM');

        // The new lines are Open, and the repeated reference is flagged at once.
        $new = BankStatement::query()->latest('id')->firstOrFail()->transactions()->orderBy('transaction_date')->orderBy('id')->get();
        $this->assertSame([3, 3], [$new->count(), $new->where('status', BankTransactionStatus::Open)->count()]);
        $this->assertSame([null, null, $gcash->id], $new->pluck('duplicate_of_id')->all());
        $this->assertSame([
            'Flagged as Duplicate reference: the line of 2026-12-15 in BDO Savings already has this reference number.',
            'Imported from statement.csv.',
        ], $this->history($new[2]));

        // Nothing is written when nothing changes.
        $this->patch(route('bank-recon.transactions.update', $gcash), ['status' => 'used', 'remarks' => 'Juan dela Cruz, order 14']);
        $this->assertSame(4, BankTransactionEvent::query()->where('bank_transaction_id', $gcash->id)->count());

        // The list of uploads shows both, with their numbers.
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('statements.0.type', 'CSV')->where('statements.0.rows', 3)->where('statements.0.skipped', 2)->where('statements.0.flagged', 1)
            ->where('statements.0.uploaded_on', '2027-01-02')->where('statements.0.uploaded_at', '6:00 PM')
            ->where('statements.0.uploaded_by', $this->user->name)
            ->where('statements.1.rows', 25)->where('statements.1.skipped', 0)->where('statements.1.flagged', 0)->where('statements.1.uploaded_at', '2:00 PM'));

        // Another company cannot read the history.
        $this->actingAs($this->otherCompany->owner()->firstOrFail());
        $this->getJson(route('bank-recon.transactions.history', $gcash))->assertNotFound();
    }

    public function test_a_signed_amount_column_and_day_first_dates_are_read(): void
    {
        $file = "Date;x\nDate,Details,Amount\n31/12/2026,Payment,\"-1,200.50\"\n15-Jan-2027,Deposit,(300)\nJan 16 2027,Deposit,₱450\n";

        $this->import($file, ['header_row' => 2, 'date_order' => 'dmy', 'columns' => ['date' => 0, 'description' => 1, 'amount' => 2]]);

        $this->assertSame(
            [['2026-12-31', '1200.50', '0.00'], ['2027-01-15', '300.00', '0.00'], ['2027-01-16', '0.00', '450.00']],
            BankTransaction::query()->orderBy('transaction_date')->get()
                ->map(fn (BankTransaction $line) => [substr($line->transaction_date, 0, 10), $line->debit, $line->credit])->all(),
        );
        $this->assertSame('1200.51', StatementMapping::money('1,200.505'));
        $this->assertNull(StatementMapping::money('12-01'));
    }

    public function test_an_excel_file_is_read(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Date', 'Reference', 'Particulars', 'Withdrawal', 'Deposit', 'Balance']));
        $writer->addRow(new Row([new DateTimeCell(new DateTimeImmutable('2026-12-01'), new Style(format: 'yyyy-mm-dd')), ...Row::fromValues([100234, 'Deposit', null, 1500.5, 1500.5])->cells]));
        // A date that Excel kept as a day number.
        $writer->addRow(Row::fromValues([46359, 100235, 'Deposit', null, 20, 1520.5]));
        $writer->close();

        $this->upload((string) file_get_contents($path), 'BDO Savings', 'soa.xlsx')->assertSessionHasNoErrors();
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload.mapping.header_row', 1)
            ->where('upload.mapping.columns', self::MAPPING['columns']));
        $this->post(route('bank-recon.statements.import'), [...self::MAPPING, 'header_row' => 1])->assertSessionHasNoErrors();

        $lines = BankTransaction::query()->orderBy('id')->get();
        $this->assertSame(['2026-12-01', '100234', '1500.50'], [substr($lines[0]->transaction_date, 0, 10), $lines[0]->reference, $lines[0]->credit]);
        $this->assertSame('2026-12-03', substr($lines[1]->transaction_date, 0, 10));
    }

    public function test_bad_uploads_and_setups_are_refused(): void
    {
        $this->upload('x', 'BDO Savings', 'statement.pdf')->assertSessionHasErrors('file');
        $this->upload("PK\x03\x04junk", 'BDO Savings', 'statement.csv')->assertSessionHasErrors('file');
        $this->upload('not a zip', 'BDO Savings', 'statement.xlsx')->assertSessionHasErrors('file');
        $this->upload(str_repeat("1,2,3\n", 400000))->assertSessionHasErrors('file');
        // Neither the form nor the file names the account.
        $this->upload(self::sample(), '')->assertSessionHasErrors('account_label');

        // No file waiting.
        $this->post(route('bank-recon.statements.import'), self::MAPPING)->assertInertiaFlash('toast.type', 'error');

        $this->upload(self::sample());
        $this->post(route('bank-recon.statements.import'), [...self::MAPPING, 'columns' => ['date' => 0]])->assertSessionHasErrors('columns.amount');
        $this->post(route('bank-recon.statements.import'), [...self::MAPPING, 'columns' => ['date' => 0, 'amount' => 4, 'debit' => 3]])
            ->assertSessionHasErrors('columns.amount');
        // The description is not a date, so nothing can be read.
        $this->post(route('bank-recon.statements.import'), [...self::MAPPING, 'columns' => ['date' => 2, 'amount' => 4]])
            ->assertSessionHasErrors('columns.date');
        $this->assertSame(0, BankStatement::query()->count());

        $this->delete(route('bank-recon.statements.cancel'))->assertRedirect();
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_search_finds_a_reference_or_an_amount(): void
    {
        $this->import();

        $this->assertSame(25, $this->total([]));
        $this->assertSame(1, $this->total(['search' => '120400721']));
        $this->assertSame(2, $this->total(['search' => 'ck000']));
        // Three deposits of 1,500.00, however the amount is typed. Plain digits
        // may also be part of a reference number; the amounts come first.
        $this->assertSame(6, $this->total(['search' => '1500']));
        $this->get(route('bank-recon.index', ['search' => '1500']))->assertInertia(fn (Assert $page) => $page
            ->where('transactions.data.0.credit', '1500.00')->where('transactions.data.2.credit', '1500.00')
            ->where('transactions.data.3.reference', 'IN2026121500001'));
        $this->assertSame(3, $this->total(['search' => '1,500']));
        $this->assertSame(3, $this->total(['search' => '1500.00']));
        $this->assertSame(3, $this->total(['search' => '₱1,500.00']));
        // A debit, and a number that is an amount and part of no reference.
        $this->assertSame(1, $this->total(['search' => '8,412.37']));
        $this->assertSame(0, $this->total(['search' => '1501']));
        $this->assertSame(3, $this->total(['search' => 'pesonet']));
        $this->assertSame(0, $this->total(['search' => '100%']));

        $this->assertSame(3, $this->total(['from' => '2026-12-14', 'to' => '2026-12-14']) + $this->total(['from' => '2026-12-16']) + 1);
        $this->assertSame(25, $this->total(['account' => 'BDO Savings', 'statement' => (string) BankStatement::query()->sole()->id]));
        $this->assertSame(0, $this->total(['account' => 'Other']));
        $this->assertSame(25, $this->total(['from' => 'x', 'status' => 'x', 'statement' => "1' or 1=1"]));

        $this->get(route('bank-recon.index'))->assertInertia(fn (Assert $page) => $page->component('bank-recon/index')
            ->has('transactions.data', 25)->where('transactions.data.0.date', '2026-12-15')
            ->where('transactions.data.0.credit', '15.60')->where('hasTransactions', true));
    }

    public function test_a_status_change_is_recorded_and_counted(): void
    {
        $this->import();
        $this->travelTo('2027-01-02 02:00:00');
        $line = BankTransaction::query()->where('reference', 'IB2026120100417')->sole();
        $list = route('bank-recon.index', ['search' => '1,500']);

        $this->from($list)->patch(route('bank-recon.transactions.update', $line), ['status' => 'used'])->assertRedirect($list);

        $line->refresh();
        $this->assertSame(BankTransactionStatus::Used, $line->status);
        $this->assertSame([$this->user->id, $this->user->name, '2027-01-02 02:00:00'], [
            $line->status_changed_by, $line->status_changed_by_name, $line->status_changed_at?->toDateTimeString(),
        ]);

        $this->get($list)->assertInertia(fn (Assert $page) => $page
            ->where('summary.0', ['status' => 'open', 'label' => 'Open', 'count' => 2, 'debit' => '0.00', 'credit' => '3000.00'])
            ->where('summary.1', ['status' => 'used', 'label' => 'Used', 'count' => 1, 'debit' => '0.00', 'credit' => '1500.00'])
            ->where('summary.2.count', 0)
            ->where('transactions.data.2.changed_by', $this->user->name)->where('transactions.data.2.changed_at', '2 Jan 2027, 10:00 AM'));
        // The counts stay for all statuses when one is filtered.
        $this->get(route('bank-recon.index', ['status' => 'used']))->assertInertia(fn (Assert $page) => $page
            ->where('transactions.total', 1)->where('summary.0.count', 24)->where('summary.1.count', 1));

        $this->patch(route('bank-recon.transactions.update', $line), ['status' => 'done']);
        $this->assertSame(BankTransactionStatus::Done, $line->refresh()->status);
        $this->patch(route('bank-recon.transactions.update', $line), ['status' => 'paid'])->assertSessionHasErrors('status');
    }

    public function test_remarks_are_saved_without_touching_the_status(): void
    {
        $this->import();
        $line = BankTransaction::query()->where('reference', 'IB2026120100417')->sole();

        $this->patch(route('bank-recon.transactions.update', $line), ['remarks' => '  Juan dela Cruz  '])->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(['Juan dela Cruz', BankTransactionStatus::Open, null], [$line->remarks, $line->status, $line->status_changed_at]);
        $this->assertSame(1, $this->total(['search' => 'dela cruz']));

        $this->patch(route('bank-recon.transactions.update', $line), ['remarks' => '']);
        $this->assertNull($line->refresh()->remarks);
        $this->patch(route('bank-recon.transactions.update', $line), ['remarks' => str_repeat('x', 501)])->assertSessionHasErrors('remarks');
    }

    public function test_a_company_never_sees_the_statements_of_another(): void
    {
        $this->import();
        $statement = BankStatement::query()->sole();
        $line = BankTransaction::query()->firstOrFail();

        $this->actingAs($this->otherCompany->owner()->firstOrFail());

        $this->assertSame(0, $this->total([]));
        $this->assertSame(0, $this->total(['statement' => (string) $statement->id]));
        $this->get(route('bank-recon.index'))->assertInertia(fn (Assert $page) => $page
            ->where('hasTransactions', false)->where('accounts', [])->where('statements', [])->where('summary.0.count', 0));
        $this->get(route('bank-recon.statements.index'))->assertInertia(fn (Assert $page) => $page
            ->where('upload', null)->where('statements', [])->where('accounts', []));
        $this->patch(route('bank-recon.transactions.update', $line), ['status' => 'done', 'remarks' => 'x'])->assertNotFound();
        $this->delete(route('bank-recon.statements.destroy', $statement))->assertNotFound();

        // Its own import of the same file is not a duplicate of theirs, and
        // their references never flag its lines.
        $this->import()->assertInertiaFlash('toast.message', '25 lines added. 0 skipped as already uploaded. 0 flagged as Duplicate reference. 2 rows had no date or amount and were left out.');
        $this->assertSame(25, $this->total([]));
        $this->assertSame(0, $this->total(['flagged' => '1']));
        $this->assertSame(0, BankTransaction::query()->whereNotNull('duplicate_of_id')->count());
        $this->assertSame(BankTransactionStatus::Open, $line->refresh()->status);
        $this->assertNull($line->remarks);
    }

    public function test_deleting_a_statement_deletes_its_lines(): void
    {
        $this->import();

        $this->delete(route('bank-recon.statements.destroy', BankStatement::query()->sole()))->assertRedirect();

        $this->assertSame(0, BankTransaction::query()->count());
        // The setup stays for the next upload.
        $this->assertSame(1, BankImportPreset::query()->count());
    }

    public function test_only_the_owner_gets_in(): void
    {
        $this->actingAs(User::factory()->create(['company_id' => $this->company->id]));
        $this->get(route('bank-recon.index'))->assertForbidden();

        auth()->logout();
        $this->get(route('bank-recon.index'))->assertRedirect(route('login'));
    }
}
