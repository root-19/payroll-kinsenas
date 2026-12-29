<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Passkeys\Passkey;

/**
 * The one phone an employee times in with. Its passkey is missing when the
 * employee deleted it.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $user_id
 * @property int|null $passkey_id
 * @property string $name
 * @property Carbon $agreed_at
 * @property Carbon $created_at
 * @property-read Passkey|null $passkey
 */
#[Fillable(['company_id', 'employee_id', 'user_id', 'passkey_id', 'name', 'agreed_at'])]
class ClockPhone extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['agreed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Passkey, $this>
     */
    public function passkey(): BelongsTo
    {
        return $this->belongsTo(Passkey::class);
    }
}
