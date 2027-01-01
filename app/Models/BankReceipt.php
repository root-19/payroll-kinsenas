<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The picture of a payment, attached to the bank line it belongs to.
 *
 * @property int $id
 * @property int $bank_transaction_id
 * @property string $path
 * @property string $file_hash SHA-256 of the file
 * @property string $mime_type
 * @property int $size
 * @property int|null $uploaded_by
 * @property string $uploaded_by_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property BankTransaction|null $transaction
 */
#[Fillable(['company_id', 'bank_transaction_id', 'path', 'file_hash', 'mime_type', 'size', 'uploaded_by', 'uploaded_by_name'])]
class BankReceipt extends Model
{
    use BelongsToCompany;

    /**
     * Receipts are private files, shown through the bank-recon.receipts.show route.
     */
    public const string DISK = 'local';

    public const string FOLDER = 'bank-receipts';

    protected static function booted(): void
    {
        // Only once the deletion is certain: a rolled back transaction
        // must not leave a row without its file.
        static::deleted(function (BankReceipt $receipt): void {
            DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($receipt->path));
        });
    }

    /**
     * @return BelongsTo<BankTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'bank_transaction_id');
    }

    /**
     * The files of a company, to delete them after the company itself: its
     * rows go with it in the database, without the models being asked.
     *
     * @return list<string>
     */
    public static function pathsOf(Company $company): array
    {
        return Schema::hasTable('bank_receipts')
            ? array_values(self::query()->where('company_id', $company->id)->pluck('path')->all())
            : [];
    }

    public function url(): string
    {
        return route('bank-recon.receipts.show', $this, absolute: false);
    }
}
