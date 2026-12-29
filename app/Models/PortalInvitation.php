<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An open link with which one employee can set up a login.
 *
 * @property int $id
 * @property int $employee_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property int|null $created_by
 * @property-read Company $company
 * @property-read Employee|null $employee
 */
#[Fillable(['company_id', 'employee_id', 'token_hash', 'expires_at', 'created_by'])]
#[Hidden(['token_hash'])]
class PortalInvitation extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /**
     * Null once the employee was deleted.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
