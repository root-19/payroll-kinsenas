<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Days added to or taken from a balance by hand, with the reason. Adjustments
 * are not edited: a wrong one is corrected by another.
 *
 * @property int $id
 * @property int $leave_balance_id
 * @property numeric-string $days
 * @property string $reason
 * @property int|null $created_by
 * @property-read User|null $author
 * @property Carbon|null $created_at
 */
#[Fillable(['company_id', 'leave_balance_id', 'days', 'reason', 'created_by'])]
class LeaveAdjustment extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
