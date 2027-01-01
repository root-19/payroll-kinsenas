<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The column setup that was last used for the files of one bank account.
 *
 * @property int $id
 * @property string $account_label
 * @property int $header_row
 * @property string $date_order mdy or dmy
 * @property array<string, int|null> $columns Column positions by field, from 0
 * @property list<string>|null $headers The column names of the file the setup was made for
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['account_label', 'header_row', 'date_order', 'columns', 'headers'])]
class BankImportPreset extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['columns' => 'array', 'headers' => 'array'];
    }
}
