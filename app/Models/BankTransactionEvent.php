<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry in the history of a bank transaction. Never changed afterwards.
 *
 * @property int $id
 * @property int $bank_transaction_id
 * @property string $event imported, status, remarks, reference_filled or flagged
 * @property string $description A full sentence
 * @property int|null $user_id
 * @property string $user_name
 * @property CarbonImmutable $created_at
 */
#[Fillable(['company_id', 'bank_transaction_id', 'event', 'description', 'user_id', 'user_name'])]
class BankTransactionEvent extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * Add an entry to the history of a line.
     */
    public static function record(BankTransaction $line, string $event, string $description, User $user): void
    {
        self::query()->create([
            'company_id' => $line->company_id,
            'bank_transaction_id' => $line->id,
            'event' => $event,
            'description' => $description,
            'user_id' => $user->id,
            'user_name' => $user->name,
        ]);
    }
}
