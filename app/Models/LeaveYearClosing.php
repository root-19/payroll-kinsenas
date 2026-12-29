<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $year
 * @property int|null $closed_by
 * @property-read User|null $closer
 * @property Carbon|null $created_at
 */
#[Fillable(['company_id', 'year', 'closed_by'])]
class LeaveYearClosing extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    /**
     * @return HasMany<LeaveYearClosingLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(LeaveYearClosingLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
