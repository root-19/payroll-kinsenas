<?php

namespace Tests\Feature\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Models\BankReceipt;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\BankTransactionEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Company\CompanyTestCase;

/**
 * Receipt pictures. The lines come from the export fixture: two transfers
 * from another bank with long references, three with short ones and the same
 * description, and four lines without a reference.
 */
class BankReceiptTest extends CompanyTestCase
{
    private const array MAPPING = [
        'header_row' => 1,
        'date_order' => 'mdy',
        'columns' => [
            'date' => 7, 'reference' => 10, 'description' => 14, 'counterparty' => 3, 'debit' => null, 'credit' => null,
            'amount' => 5, 'indicator' => 6, 'balance' => null,
        ],
    ];

    private const string HEADER = 'Account number(BBAN),Account name,Counter party account number,Counter party name,Currency,Amount,'
        .'Credit/debit indicator,Book date,Transaction type,Transaction group,Transaction reference,Instructed currency,'
        ."currency exchange rate,Instructed amount,Description,Category,Check number\n";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Without a date on the picture, the last 180 days are looked at.
        $this->travelTo('2027-01-02 02:00:00');
        $this->import((string) file_get_contents(base_path('tests/Fixtures/bank-export-indicator-sample.csv')));
    }

    private function import(string $contents, string $account = ''): void
    {
        $this->post(route('bank-recon.statements.store'), [
            'account_label' => $account, 'file' => UploadedFile::fake()->createWithContent('export.csv', $contents),
        ])->assertSessionHasNoErrors();
        $this->post(route('bank-recon.statements.import'), self::MAPPING)->assertSessionHasNoErrors();
    }

    /**
     * One more line of the export: a credit on 30 December 2026.
     */
    private static function row(string $reference, string $description, string $amount = '750.00'): string
    {
        return "009900123456,Kinsena Demo Trading SAVINGS Account,,Received from BDO Account,PHP,{$amount},Credit,\"Dec 30, 2026\","
            ."General,Transaction,{$reference},PHP,,{$amount},{$description},,\n";
    }

    /**
     * A picture. Each size is another file, with another hash.
     */
    private static function picture(int $size = 40): UploadedFile
    {
        return UploadedFile::fake()->image('receipt.png', $size, $size);
    }

    /**
     * Send one picture with what was read from it.
     *
     * @param  array<string, mixed>  $reading
     * @return TestResponse<Response>
     */
    private function check(array $reading, ?UploadedFile $picture = null): TestResponse
    {
        return $this->post(route('bank-recon.receipts.check'), ['image' => $picture ?? self::picture(), ...$reading], ['Accept' => 'application/json']);
    }

    private function line(string $reference): BankTransaction
    {
        return BankTransaction::query()->where('reference', $reference)->sole();
    }

    /**
     * @return list<string>
     */
    private function history(BankTransaction $line): array
    {
        return array_values(BankTransactionEvent::query()->where('bank_transaction_id', $line->id)->latest('id')->pluck('description')->all());
    }

    public function test_one_line_with_the_reference_gets_the_picture_and_keeps_its_status(): void
    {
        $line = $this->line('DEMOPHM2XXXB000000045670123');

        // The receipt shows the last digits, in groups, with the amount.
        $this->check(['references' => ['0000 4567 0123'], 'amount' => '1,000.00', 'date' => '2026-12-29'])->assertOk()
            ->assertJsonPath('outcome', 'attached')->assertJsonPath('line.id', $line->id)->assertJsonPath('line.status', 'open')
            ->assertJsonPath('strong.0.matched', ['field' => 'reference', 'text' => '45670123'])
            ->assertJsonCount(1, 'line.receipts');

        $receipt = BankReceipt::query()->sole();
        $this->assertSame([$this->company->id, $line->id, $this->user->name, 'image/png'], [
            $receipt->company_id, $receipt->bank_transaction_id, $receipt->uploaded_by_name, $receipt->mime_type,
        ]);
        $this->assertStringStartsWith('bank-receipts/', $receipt->path);
        $this->assertStringNotContainsString('receipt', basename($receipt->path));
        Storage::disk('local')->assertExists($receipt->path);
        $this->assertSame([BankTransactionStatus::Open, null], [$line->refresh()->status, $line->remarks]);
        $this->assertSame('Receipt picture attached (matched by reference).', $this->history($line)[0]);

        // The same picture again, in the same batch or later, is not attached twice.
        $this->check(['references' => ['45670999']])->assertJsonPath('outcome', 'same_picture')->assertJsonPath('line.id', $line->id);
        $this->assertSame(1, BankReceipt::query()->count());

        // Letters and digits that look alike are read as each other.
        $other = $this->line('DEMOPHM2XXXB000000045670999');
        $this->check(['references' => ['DEMOPHM2XXX8OOOOOOO4567O999'], 'amount' => '2500'], self::picture(41))
            ->assertJsonPath('outcome', 'attached')->assertJsonPath('line.id', $other->id);

        // The list shows the picture on the row.
        $this->get(route('bank-recon.index', ['search' => '45670999']))->assertInertia(fn (Assert $page) => $page
            ->has('transactions.data.0.receipts', 1)
            ->where('transactions.data.0.receipts.0.url', route('bank-recon.receipts.show', $other->receipts()->sole(), absolute: false)));
        $this->get(route('bank-recon.receipts.show', $receipt))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_an_amount_alone_never_attaches_a_picture(): void
    {
        // The only line of 3,200.00 in the system, on the date of the receipt.
        $this->check(['amount' => '3200.00', 'date' => '2026-12-28'])->assertOk()
            ->assertJsonPath('outcome', 'choice')->assertJsonCount(0, 'strong')->assertJsonCount(1, 'weak')
            ->assertJsonPath('weak.0.reference', '026300200003')->assertJsonPath('weak.0.matched', null);
        // Too far from the date, money out, or nothing read at all.
        $this->check(['amount' => '3200.00', 'date' => '2026-12-31'])->assertJsonPath('outcome', 'none');
        $this->check(['amount' => '4200.00', 'date' => '2026-12-29'])->assertJsonPath('outcome', 'none');
        $this->check([])->assertJsonPath('outcome', 'none');
        // A short number is in too many references to count.
        $this->check(['references' => ['0263002']])->assertJsonPath('outcome', 'none');

        $this->assertSame(0, BankReceipt::query()->count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_several_lines_or_another_amount_need_a_choice(): void
    {
        // Three references hold this number.
        $this->check(['references' => ['0263002000']])->assertJsonPath('outcome', 'choice')->assertJsonCount(3, 'strong');

        // The reference fits one line, but the picture shows another amount.
        $this->check(['references' => ['026300200003'], 'amount' => '3,000.00'])
            ->assertJsonPath('outcome', 'choice')->assertJsonCount(1, 'strong')
            ->assertJsonPath('amountRead', '3000.00')->assertJsonPath('amountOfLine', '3200.00');

        $this->assertSame(0, BankReceipt::query()->count());

        // The user picks the line. Nothing but the picture changes.
        $line = $this->line('026300200003');
        $this->post(route('bank-recon.receipts.store', $line), ['image' => self::picture()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('line.id', $line->id)->assertJsonPath('line.status', 'open');
        // Sent again after a failed connection: still one picture.
        $this->post(route('bank-recon.receipts.store', $line), ['image' => self::picture()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, $line->receipts()->count());
        $this->assertSame(['Receipt picture attached.', 'Imported from export.csv.'], $this->history($line));
    }

    public function test_a_line_that_is_already_marked_or_has_a_picture_is_shown_and_not_touched(): void
    {
        $line = $this->line('026300200003');
        $this->patch(route('bank-recon.transactions.update', $line), ['status' => 'used', 'remarks' => 'Juan dela Cruz']);

        $this->check(['references' => ['026300200003'], 'amount' => '3200.00'])->assertJsonPath('outcome', 'used')
            ->assertJsonPath('line.status', 'used')->assertJsonPath('line.remarks', 'Juan dela Cruz')
            ->assertJsonPath('line.changed_by', $this->user->name)->assertJsonPath('line.changed_at', '2 Jan 2027, 10:00 AM');
        $this->assertSame(0, BankReceipt::query()->count());

        // Attaching anyway is a separate step, with a status of its own choice.
        $this->post(route('bank-recon.receipts.store', $line), ['image' => self::picture(), 'status' => 'done', 'remarks' => ''], ['Accept' => 'application/json'])
            ->assertJsonPath('line.status', 'done')->assertJsonPath('line.remarks', 'Juan dela Cruz');

        // Two pictures of one batch for the same line: the second is not attached.
        $open = $this->line('026300200001');
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00'], self::picture(41))->assertJsonPath('outcome', 'attached');
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00'], self::picture(42))->assertJsonPath('outcome', 'used')
            ->assertJsonPath('line.status', 'open')->assertJsonCount(1, 'line.receipts');
        $this->assertSame(1, $open->receipts()->count());
    }

    public function test_a_picture_is_matched_on_the_description_too(): void
    {
        $this->import(self::HEADER
            // No reference, as on a line from a PDF; the number is in the description.
            .self::row('', 'PC-NDBMOB-20261230-55443322 DBFT')
            // The reference of one line is in the description of another.
            .self::row('REF77889900', 'FT SA-SA DIGIFI POB DBFT', '800.00')
            .self::row('', 'PAYMENT REF77889900 BRANCH', '800.00'), 'Second account');

        $line = BankTransaction::query()->where('description', 'PC-NDBMOB-20261230-55443322 DBFT')->sole();
        // The date in it is not kept: many lines have the same one.
        $this->assertSame(['55443322 2026123055443322', null], [
            $line->description_match, $this->line('REF77889900')->description_match,
        ]);

        // Words that many descriptions share never match.
        $this->check(['references' => ['FT SA-SA DIGIFI POB DBFT', 'DIGIFIPOB', 'PCNDBMOB']])->assertJsonPath('outcome', 'none');

        // Two lines hold the number, one in each field.
        $this->check(['references' => ['REF77889900'], 'date' => '2026-12-30'])->assertJsonPath('outcome', 'choice')
            ->assertJsonCount(2, 'strong')
            ->assertJsonPath('strong.0.matched.field', 'description')->assertJsonPath('strong.1.matched.field', 'reference');

        // The number printed in two pieces, read as one.
        // A part in the middle of a number is shown, but proves too little.
        $this->check(['references' => ['1230554433'], 'amount' => '750.00'], self::picture(43))->assertJsonPath('outcome', 'choice')
            ->assertJsonPath('strong.0.id', $line->id);
        $this->check(['references' => ['20261230'], 'amount' => '750.00'], self::picture(43))->assertJsonPath('outcome', 'none');

        $this->check(['references' => ['2026123055443322'], 'amount' => '750.00'], self::picture(41))->assertJsonPath('outcome', 'attached')
            ->assertJsonPath('line.id', $line->id)->assertJsonPath('strong.0.matched', ['field' => 'description', 'text' => '2026123055443322']);
        // One whole number of the description is enough; the line has its picture by now.
        $this->check(['references' => ['55443322'], 'amount' => '750.00'], self::picture(42))->assertJsonPath('outcome', 'used')->assertJsonPath('line.id', $line->id);
        $this->assertSame(1, BankReceipt::query()->count());
    }

    public function test_a_picture_attaches_by_itself_only_when_everything_agrees(): void
    {
        $line = $this->line('026300200003');
        $reading = ['references' => ['026300200003'], 'amount' => '3200.00', 'date' => '2026-12-27'];

        // No amount was read, the date is days away, or only a part of the reference was read.
        $this->check([...$reading, 'amount' => ''])->assertJsonPath('outcome', 'choice')->assertJsonPath('strong.0.id', $line->id);
        $this->check([...$reading, 'date' => '2026-12-30'])->assertJsonPath('outcome', 'choice')->assertJsonPath('strong.0.id', $line->id);
        $this->check([...$reading, 'references' => ['300200003']])->assertJsonPath('outcome', 'choice')->assertJsonCount(1, 'strong');
        // Money out is never matched by itself, however well the number fits.
        $this->check(['references' => ['026300117788'], 'amount' => '4200.00', 'date' => '2026-12-29'])
            ->assertJsonPath('outcome', 'choice')->assertJsonPath('strong.0.debit', '4200.00');
        // A date or a word is no number of a payment.
        $this->check(['references' => ['20261227', 'RECEIVED1'], 'amount' => '3200.00'])->assertJsonPath('outcome', 'none');
        $this->assertSame(0, BankReceipt::query()->count());

        // Zeros in front do not matter, and a day of difference is fine.
        $this->check([...$reading, 'references' => ['00026300200003'], 'date' => '2026-12-28'])->assertJsonPath('outcome', 'attached');

        // The same picture for another line is not attached without saying so.
        $other = $this->line('026300200002');
        $this->post(route('bank-recon.receipts.store', $other), ['image' => self::picture()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('outcome', 'same_picture')->assertJsonPath('line.id', $line->id);
        $this->from(route('bank-recon.index'))->post(route('bank-recon.receipts.store', $other), ['image' => self::picture()])
            ->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(0, $other->receipts()->count());
        $this->post(route('bank-recon.receipts.store', $other), ['image' => self::picture(), 'anyway' => '1'], ['Accept' => 'application/json'])
            ->assertJsonPath('outcome', 'attached');
        $this->assertSame([1, 2], [$other->receipts()->count(), BankReceipt::query()->count()]);
    }

    public function test_marking_together_only_touches_lines_with_a_picture(): void
    {
        $withPicture = $this->line('026300200001');
        $without = $this->line('026300200002');
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00'])->assertJsonPath('outcome', 'attached');

        $this->postJson(route('bank-recon.receipts.mark'), ['lines' => [$withPicture->id, $without->id, 999999], 'status' => 'used'])
            ->assertOk()->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.status', 'used');

        $this->assertSame([BankTransactionStatus::Used, BankTransactionStatus::Open], [$withPicture->refresh()->status, $without->refresh()->status]);
        $this->assertSame($this->user->name, $withPicture->status_changed_by_name);
        $this->assertSame('Status changed from Open to Used.', $this->history($withPicture)[0]);
        $this->assertCount(1, $this->history($without));

        $this->postJson(route('bank-recon.receipts.mark'), ['lines' => [$withPicture->id], 'status' => 'open'])->assertUnprocessable();
        $this->postJson(route('bank-recon.receipts.mark'), ['lines' => range(1, 31), 'status' => 'done'])->assertUnprocessable();
    }

    public function test_a_picture_is_attached_and_removed_from_the_row(): void
    {
        $line = $this->line('026300200002');
        $list = route('bank-recon.index');

        $this->from($list)->post(route('bank-recon.receipts.store', $line), ['image' => self::picture(), 'status' => 'done', 'remarks' => 'Ana Reyes'])
            ->assertRedirect($list)->assertInertiaFlash('toast.message', 'Receipt picture attached.');
        $receipt = BankReceipt::query()->sole();
        $this->assertSame([BankTransactionStatus::Done, 'Ana Reyes'], [$line->refresh()->status, $line->remarks]);

        $this->from($list)->delete(route('bank-recon.receipts.destroy', $receipt))->assertRedirect($list);
        $this->assertSame(0, BankReceipt::query()->count());
        Storage::disk('local')->assertMissing($receipt->path);
        $this->assertSame([
            'Receipt picture removed.', 'Status changed from Open to Done.', 'Remarks set to "Ana Reyes".', 'Receipt picture attached.',
            'Imported from export.csv.',
        ], $this->history($line));
        // Removing the picture leaves the status as it is.
        $this->assertSame(BankTransactionStatus::Done, $line->refresh()->status);

        // Only pictures, and not too large.
        foreach ([
            UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->createWithContent('receipt.png', '<?php echo 1;'),
            UploadedFile::fake()->image('receipt.png')->size(5200),
        ] as $file) {
            $this->post(route('bank-recon.receipts.store', $line), ['image' => $file])->assertSessionHasErrors('image');
        }

        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_deleting_a_statement_deletes_the_pictures_of_its_lines(): void
    {
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00'])->assertJsonPath('outcome', 'attached');
        $path = BankReceipt::query()->sole()->path;

        $this->delete(route('bank-recon.statements.destroy', BankStatement::query()->sole()))->assertRedirect();

        $this->assertSame(0, BankReceipt::query()->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_company_never_reaches_the_pictures_of_another(): void
    {
        $line = $this->line('026300200001');
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00'])->assertJsonPath('outcome', 'attached');
        $receipt = BankReceipt::query()->sole();

        $this->actingAs($this->otherCompany->owner()->firstOrFail());

        $this->get(route('bank-recon.receipts.show', $receipt))->assertNotFound();
        $this->delete(route('bank-recon.receipts.destroy', $receipt))->assertNotFound();
        $this->post(route('bank-recon.receipts.store', $line), ['image' => self::picture(41)])->assertNotFound();
        // Neither their references nor the picture they already used are known here.
        $this->check(['references' => ['026300200001'], 'amount' => '1500.00', 'date' => '2026-12-28'])->assertJsonPath('outcome', 'none');
        $this->postJson(route('bank-recon.receipts.mark'), ['lines' => [$line->id], 'status' => 'done'])->assertJsonCount(0, 'lines');

        $this->assertSame([1, BankTransactionStatus::Open], [BankReceipt::query()->count(), $line->refresh()->status]);
        Storage::disk('local')->assertExists($receipt->path);

        auth()->logout();
        $this->get(route('bank-recon.receipts.show', $receipt))->assertRedirect(route('login'));
    }
}
