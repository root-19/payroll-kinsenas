<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One imported bank statement file.
 *
 * @property int $id
 * @property string $account_label
 * @property string|null $period_start Y-m-d
 * @property string|null $period_end Y-m-d
 * @property string $original_filename
 * @property string|null $source csv, xlsx or pdf
 * @property int $matched_count Lines of an earlier PDF that got their reference from this file
 * @property int|null $uploaded_by
 * @property string $uploaded_by_name
 * @property int $row_count
 * @property int $skipped_count
 * @property int $skipped_marked_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['account_label', 'period_start', 'period_end', 'original_filename', 'source', 'uploaded_by', 'uploaded_by_name', 'row_count', 'skipped_count', 'skipped_marked_count', 'matched_count'])]
class BankStatement extends Model
{
    use BelongsToCompany;

    /**
     * @return HasMany<BankTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }
}
