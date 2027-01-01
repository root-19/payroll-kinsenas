<?php

namespace App\Http\Controllers\BankRecon;

use App\Enums\BankTransactionStatus;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\BankRecon\ReceiptRequest;
use App\Models\BankReceipt;
use App\Models\BankTransaction;
use App\Models\BankTransactionEvent;
use App\Models\Company;
use App\Models\User;
use App\Support\BankRecon\StatementMapping;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Receipt pictures: finding the bank line that a picture belongs to, and
 * keeping the picture with that line as proof. A status is never set here
 * unless the user chose it.
 */
class BankReceiptController extends Controller
{
    use ShowsToasts;

    private const int MATCHES = 20;

    /**
     * Take one picture with what was read from it. It is attached here only
     * when everything agrees: exactly one line holds the number, as its whole
     * reference, the end of it or a whole number of its description; the line
     * is money in, still Open and without a picture; and the amount and the
     * date on the picture are those of the line. In every other case the
     * lines that may fit are returned and the user decides. What was read is
     * never trusted on its own, and an amount alone is no proof.
     */
    public function check(ReceiptRequest $request): JsonResponse
    {
        $company = $request->company();
        $reading = $request->validate([
            'references' => ['array', 'max:10'],
            'references.*' => ['string', 'max:60'],
            'amount' => ['nullable', 'string', 'max:30'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $file = $request->file('image');
        $amount = StatementMapping::money((string) ($reading['amount'] ?? ''));
        $date = $reading['date'] ?? null;

        $same = $this->heldPicture($company, $file);

        if ($same !== null) {
            return response()->json(['outcome' => 'same_picture', 'line' => self::line($same), 'strong' => [], 'weak' => []]);
        }

        $strong = $this->byNumber($company, $reading['references'] ?? [], $date);
        $weak = $this->byAmount($company, $amount, $date, $strong->modelKeys());
        $answer = fn (string $outcome, ?BankTransaction $line = null, array $more = []): JsonResponse => response()->json([
            'outcome' => $outcome,
            'line' => $line === null ? null : self::line($line->load('receipts')),
            'strong' => $strong->map(self::line(...))->values(),
            'weak' => $weak->map(self::line(...))->values(),
            ...$more,
        ]);

        if ($strong->count() !== 1) {
            return $answer($strong->isEmpty() && $weak->isEmpty() ? 'none' : 'choice');
        }

        $line = $strong->firstOrFail();
        $isIn = bccomp($line->credit, '0', 2) > 0;
        $lineAmount = $isIn ? $line->credit : $line->debit;

        if ($amount !== null && bccomp($amount, $lineAmount, 2) !== 0) {
            // The number fits, but the picture shows another amount.
            return $answer('choice', null, ['amountRead' => $amount, 'amountOfLine' => $lineAmount]);
        }

        $isNear = $date === null || abs(CarbonImmutable::parse($date)->diffInDays(substr($line->transaction_date, 0, 10))) <= 1;

        if (! $line->getAttribute('matched_whole') || ! $isIn || $amount === null || ! $isNear) {
            return $answer('choice');
        }

        $receipt = $this->attach($line, $file, $request->user(), 'Receipt picture attached (matched by reference).', onlyIfFree: true);

        return $receipt === null
            ? $answer('used', $line->refresh())
            : $answer('attached', $line, ['receipt' => $receipt->id]);
    }

    /**
     * Attach a picture to the line that the user chose. The status and the
     * remarks change only when they were sent along. A picture that is
     * already on another line is attached only when the user says so again.
     */
    public function store(ReceiptRequest $request, BankTransaction $bankTransaction): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $file = $request->file('image');
        $other = $this->heldPicture($request->company(), $file, except: $bankTransaction);

        if ($other !== null && ! $request->boolean('anyway')) {
            return self::isFromPanel($request)
                ? response()->json(['outcome' => 'same_picture', 'line' => self::line($other)])
                : $this->backWithToast('This picture is already on another line, so it was not attached. Use Upload receipt pictures to attach it anyway.', 'error');
        }

        $receipt = DB::transaction(function () use ($request, $bankTransaction, $file, $user): BankReceipt {
            $receipt = $this->attach($bankTransaction, $file, $user, 'Receipt picture attached.') ?? abort(409);
            $bankTransaction->changeRemarks((string) $request->validated('remarks'), $user, keepWhenEmpty: true);
            $bankTransaction->changeStatus(BankTransactionStatus::tryFrom((string) $request->validated('status')), $user);
            $bankTransaction->save();

            return $receipt;
        });

        return self::isFromPanel($request)
            ? response()->json(['outcome' => 'attached', 'receipt' => $receipt->id, 'line' => self::line($bankTransaction->load('receipts'))])
            : $this->backWithToast('Receipt picture attached.');
    }

    /**
     * Mark several lines at once, after their pictures were attached. Lines
     * without a picture are left alone, whatever was asked.
     */
    public function mark(Request $request): JsonResponse
    {
        $company = $request->user()->company ?? abort(403);
        $input = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:30'],
            'lines.*' => ['integer'],
            'status' => ['required', Rule::in([BankTransactionStatus::Used->value, BankTransactionStatus::Done->value])],
        ]);

        $marked = DB::transaction(function () use ($company, $input, $request): array {
            $marked = [];
            $lines = $company->hasMany(BankTransaction::class)->whereKey($input['lines'])->whereHas('receipts')->with('receipts')->get();

            foreach ($lines as $line) {
                $line->changeStatus(BankTransactionStatus::from($input['status']), $request->user());
                $line->save();
                $marked[] = self::line($line);
            }

            return $marked;
        });

        return response()->json(['lines' => $marked]);
    }

    public function show(BankReceipt $bankReceipt): StreamedResponse
    {
        abort_unless(Storage::disk(BankReceipt::DISK)->exists($bankReceipt->path), 404);

        return Storage::disk(BankReceipt::DISK)->response($bankReceipt->path, headers: [
            'Content-Type' => $bankReceipt->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, BankReceipt $bankReceipt): JsonResponse|RedirectResponse
    {
        // The file goes once this is through: see BankReceipt.
        DB::transaction(function () use ($request, $bankReceipt): void {
            if ($bankReceipt->transaction !== null) {
                BankTransactionEvent::record($bankReceipt->transaction, 'receipt_removed', 'Receipt picture removed.', $request->user());
            }

            $bankReceipt->delete();
        });

        return self::isFromPanel($request) ? response()->json(['removed' => true]) : $this->backWithToast('Receipt picture removed.');
    }

    /**
     * What the receipt panel shows of a line: enough to see at once whether
     * it was already used, by whom, and with which picture.
     *
     * @return array<string, mixed>
     */
    public static function line(BankTransaction $line): array
    {
        return [
            'id' => $line->id,
            'date' => substr($line->transaction_date, 0, 10),
            'account' => $line->account_label,
            'reference' => $line->reference,
            'description' => $line->description,
            'counterparty' => $line->counterparty,
            'debit' => $line->debit,
            'credit' => $line->credit,
            'status' => $line->status->value,
            'remarks' => $line->remarks,
            'changed_by' => $line->status_changed_by_name,
            'changed_at' => $line->status_changed_at?->timezone(PayPeriods::TIMEZONE)->format('j M Y, g:i A'),
            'receipts' => self::receipts($line),
            // Set on a line that was found by a number read from a picture.
            'matched' => $line->getAttribute('matched_field') === null ? null : [
                'field' => $line->getAttribute('matched_field'),
                'text' => $line->getAttribute('matched_text'),
            ],
        ];
    }

    /**
     * @return list<array{id: int, url: string, by: string, at: string|null}>
     */
    public static function receipts(BankTransaction $line): array
    {
        return array_values($line->receipts->map(fn (BankReceipt $receipt) => [
            'id' => $receipt->id,
            'url' => $receipt->url(),
            'by' => $receipt->uploaded_by_name,
            'at' => $receipt->created_at?->timezone(PayPeriods::TIMEZONE)->format('j M Y, g:i A'),
        ])->all());
    }

    /**
     * Save the picture with the line. The line is locked first, so that two
     * requests at the same moment see each other. Sending the same picture
     * for the same line again, after a failed connection for one, adds
     * nothing.
     *
     * @param  bool  $onlyIfFree  Give up when the line is no longer Open or has a picture by now
     * @return BankReceipt|null Null when the line was not free
     */
    private function attach(BankTransaction $line, UploadedFile $file, User $user, string $event, bool $onlyIfFree = false): ?BankReceipt
    {
        $hash = self::hash($file);
        // The name on disk is random; the name of the upload is not kept.
        $path = BankReceipt::FOLDER.'/'.Str::random(40).'.'.$file->extension();
        $isStored = false;

        try {
            return DB::transaction(function () use ($line, $file, $user, $event, $onlyIfFree, $hash, $path, &$isStored): ?BankReceipt {
                $locked = BankTransaction::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
                $held = $locked->receipts()->where('file_hash', $hash)->first();

                if ($held !== null) {
                    return $held;
                }

                if ($onlyIfFree && ($locked->status !== BankTransactionStatus::Open || $locked->receipts()->exists())) {
                    return null;
                }

                abort_unless(Storage::disk(BankReceipt::DISK)->put($path, (string) $file->getContent()) !== false, 500, 'The picture could not be saved.');
                $isStored = true;
                BankTransactionEvent::record($line, 'receipt_attached', $event, $user);

                return BankReceipt::query()->create([
                    'company_id' => $line->company_id,
                    'bank_transaction_id' => $line->id,
                    'path' => $path,
                    'file_hash' => $hash,
                    'mime_type' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                    'uploaded_by' => $user->id,
                    'uploaded_by_name' => $user->name,
                ]);
            });
        } catch (Throwable $exception) {
            // Nothing was saved, so the file must not stay either.
            if ($isStored) {
                Storage::disk(BankReceipt::DISK)->delete($path);
            }

            if ($exception instanceof UniqueConstraintViolationException) {
                // Another request attached this picture in the same moment.
                return $line->receipts()->where('file_hash', $hash)->first();
            }

            throw $exception;
        }
    }

    /**
     * Find the line that already has this very file, if there is one.
     */
    private function heldPicture(Company $company, UploadedFile $file, ?BankTransaction $except = null): ?BankTransaction
    {
        return $company->hasMany(BankReceipt::class)->where('file_hash', self::hash($file))
            ->when($except !== null, fn ($query) => $query->where('bank_transaction_id', '!=', $except?->id))
            ->with('transaction.receipts')->oldest('id')->first()?->transaction;
    }

    /**
     * Lines that hold one of the numbers that were read, in their reference
     * or among the telling numbers of their description. Zeros in front are
     * left out, and look-alike letters and digits are taken as equal. When a
     * date was read, the week around it is looked at first; without a date,
     * the last 180 days.
     *
     * Every hit is shown to the user. Only a whole hit may attach a picture
     * by itself: the number is the whole reference, the end of it (ten
     * characters or more), or a whole number of the description.
     *
     * @param  array<int, string>  $references
     * @return Collection<int, BankTransaction>
     */
    private function byNumber(Company $company, array $references, ?string $date): Collection
    {
        $candidates = [];

        foreach ($references as $reference) {
            $read = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($reference));
            $full = (string) BankTransaction::matchKey($reference);
            $short = ltrim($full, '0');

            // Not a date, and with enough digits to be a number of a payment.
            // Shorter than eight, a run of digits is in too many references.
            if (preg_match('/^(19|20)\d{6}$/', $read) !== 1 && preg_match_all('/\d/', $read) >= 4 && strlen($short) >= 8) {
                $candidates[$short] = $full;
            }
        }

        if ($candidates === []) {
            return new Collection;
        }

        $find = fn (string $from, string $to): Collection => $company->hasMany(BankTransaction::class)->with('receipts')
            ->where(function ($query) use ($candidates): void {
                foreach (array_keys($candidates) as $short) {
                    $query->orWhere('reference_match', 'like', "%{$short}%")->orWhere('description_match', 'like', "%{$short}%");
                }
            })
            ->whereBetween('transaction_date', [$from, $to])
            ->orderByDesc('transaction_date')->orderByDesc('id')->limit(self::MATCHES)->get();

        $today = PayPeriods::today();
        $around = $date === null ? null : CarbonImmutable::parse($date);
        $lines = $around === null
            ? $find($today->subDays(180)->toDateString(), $today->addDays(1)->toDateString())
            : $find($around->subDays(7)->toDateString(), $around->addDays(7)->toDateString());
        $lines = $lines->isEmpty() && $around !== null ? $find('2000-01-01', '2099-12-31') : $lines;

        foreach ($lines as $line) {
            $reference = (string) $line->reference_match;
            $numbers = array_map(fn (string $number) => ltrim($number, '0'), explode(' ', (string) $line->description_match));

            foreach ($candidates as $short => $full) {
                $short = (string) $short;
                $inReference = str_contains($reference, $short);

                if (! $inReference && ! str_contains((string) $line->description_match, $short)) {
                    continue;
                }

                $line->setAttribute('matched_field', $line->getAttribute('matched_field') ?? ($inReference ? 'reference' : 'description'));
                $line->setAttribute('matched_text', $line->getAttribute('matched_text') ?? $short);

                if (ltrim($reference, '0') === $short || (strlen($full) >= 10 && str_ends_with($reference, $full)) || in_array($short, $numbers, true)) {
                    $line->setAttribute('matched_whole', true);
                }
            }
        }

        return $lines;
    }

    /**
     * Money that came in with the same amount, within two days of the date.
     *
     * @param  numeric-string|null  $amount
     * @param  array<int, mixed>  $except
     * @return Collection<int, BankTransaction>
     */
    private function byAmount(Company $company, ?string $amount, ?string $date, array $except): Collection
    {
        if ($amount === null || $date === null || bccomp($amount, '0', 2) <= 0) {
            return new Collection;
        }

        return $company->hasMany(BankTransaction::class)->with('receipts')
            ->where('credit', $amount)
            ->whereBetween('transaction_date', [
                CarbonImmutable::parse($date)->subDays(2)->toDateString(), CarbonImmutable::parse($date)->addDays(2)->toDateString(),
            ])
            ->whereNotIn('id', $except)
            ->orderByDesc('transaction_date')->orderByDesc('id')->limit(self::MATCHES)->get();
    }

    private static function hash(UploadedFile $file): string
    {
        return hash('sha256', (string) $file->getContent());
    }

    /**
     * The panel asks for JSON; the control on a row is an Inertia visit.
     */
    private static function isFromPanel(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }
}
