<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\BankTransactionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One line of a bank statement.
 *
 * @property int $id
 * @property int $bank_statement_id
 * @property string $account_label
 * @property string|null $source csv, xlsx or pdf; a line from a PDF has no reference number of the bank
 * @property string $transaction_date Y-m-d
 * @property string|null $reference
 * @property string|null $reference_key The reference in lower case
 * @property string|null $reference_match The reference as a receipt reader may have seen it
 * @property string|null $description_match The telling numbers of the description, as a receipt reader may have seen them
 * @property int|null $duplicate_of_id The earliest line with the same reference
 * @property BankTransaction|null $duplicateOf
 * @property bool|null $repeats_exists
 * @property string|null $description
 * @property string|null $counterparty Who the money came from or went to, as the bank names them
 * @property numeric-string $debit
 * @property numeric-string $credit
 * @property numeric-string|null $balance
 * @property BankTransactionStatus $status
 * @property string|null $remarks
 * @property int|null $status_changed_by
 * @property string|null $status_changed_by_name
 * @property Carbon|null $status_changed_at
 * @property array<string, string> $raw
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['status', 'remarks', 'status_changed_by', 'status_changed_by_name', 'status_changed_at'])]
class BankTransaction extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'balance' => 'decimal:2',
            'status' => BankTransactionStatus::class,
            'status_changed_at' => 'datetime',
            'raw' => 'array',
        ];
    }

    /**
     * @return BelongsTo<BankStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /**
     * The earlier line that already had this reference number.
     *
     * @return BelongsTo<BankTransaction, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /**
     * Later lines that came with the reference number of this one.
     *
     * @return HasMany<BankTransaction, $this>
     */
    public function repeats(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    /**
     * @return HasMany<BankTransactionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(BankTransactionEvent::class);
    }

    /**
     * @return HasMany<BankReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(BankReceipt::class)->orderBy('id');
    }

    /**
     * Set the status and note the change in the history. Save afterwards.
     */
    public function changeStatus(?BankTransactionStatus $status, User $user): void
    {
        if ($status === null || $status === $this->status) {
            return;
        }

        BankTransactionEvent::record($this, 'status', "Status changed from {$this->status->label()} to {$status->label()}.", $user);
        $this->fill([
            'status' => $status,
            'status_changed_by' => $user->id,
            'status_changed_by_name' => $user->name,
            'status_changed_at' => now(),
        ]);
    }

    /**
     * Set the remarks and note the change in the history. Save afterwards.
     *
     * @param  bool  $keepWhenEmpty  Leave the remarks as they are when none were given
     */
    public function changeRemarks(?string $remarks, User $user, bool $keepWhenEmpty = false): void
    {
        $new = trim((string) $remarks) === '' ? null : trim((string) $remarks);
        $old = $this->remarks;

        if ($new === $old || ($new === null && $keepWhenEmpty)) {
            return;
        }

        BankTransactionEvent::record($this, 'remarks', match (true) {
            $old === null => "Remarks set to \"{$new}\".",
            $new === null => "Remarks cleared. They were \"{$old}\".",
            default => "Remarks changed from \"{$old}\" to \"{$new}\".",
        }, $user);
        $this->remarks = $new;
    }

    /**
     * A reference the way it is compared with what was read from a picture:
     * capitals and digits only, and the letters that a reader mixes up with
     * digits (O, I, L, S, B) taken for those digits.
     */
    public static function matchKey(?string $reference): ?string
    {
        $letters = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $reference));

        return $letters === '' ? null : substr(strtr($letters, 'OILSB', '01158'), 0, 100);
    }

    /**
     * The parts of a description that tell one transaction from another:
     * runs of eight or more letters and digits with at least two digits, and
     * numbers printed in pieces joined, so that "20261229-00117788" gives
     * both numbers and the two as one. Words such as "FT SA-SA DIGIFI POB
     * DBFT" give nothing, so a description like that never matches a picture.
     * Written like matchKey(), with a space between the parts.
     */
    public static function descriptionKey(?string $description): ?string
    {
        $pieces = preg_split('/[^A-Z0-9]+/', strtoupper((string) $description), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = $pieces;
        $run = [];

        // A number printed in pieces also counts as one.
        foreach ([...$pieces, ''] as $piece) {
            if ($piece !== '' && ctype_digit($piece)) {
                $run[] = $piece;

                continue;
            }

            if (count($run) > 1) {
                $tokens[] = implode('', $run);
            }

            $run = [];
        }

        // A date on its own tells nothing: many lines have the same one.
        $tokens = array_filter(
            $tokens,
            fn (string $token) => strlen($token) >= 8 && preg_match_all('/\d/', $token) >= 2 && preg_match('/^(19|20)\d{6}$/', $token) !== 1,
        );

        return $tokens === [] ? null : substr(strtr(implode(' ', array_unique($tokens)), 'OILSB', '01158'), 0, 500);
    }

    /**
     * Two references are the same when only their case differs.
     */
    public static function referenceKey(?string $reference): ?string
    {
        // Lower case can be longer than the text it came from.
        $key = mb_substr(mb_strtolower(trim((string) $reference)), 0, 100);

        return $key === '' ? null : $key;
    }
}
