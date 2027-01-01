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
     * Two references are the same when only their case differs.
     */
    public static function referenceKey(?string $reference): ?string
    {
        // Lower case can be longer than the text it came from.
        $key = mb_substr(mb_strtolower(trim((string) $reference)), 0, 100);

        return $key === '' ? null : $key;
    }
}
