<?php

namespace App\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * A record owned by one company.
 *
 * @phpstan-require-extends Model
 *
 * @property int $company_id
 */
trait BelongsToCompany
{
    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Find the record for a route, but only within the signed-in user's
     * company. Records of other companies are not found (404).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $companyId = Auth::user()?->company_id;

        if ($companyId === null) {
            return null;
        }

        return $this->newQuery()
            ->where('company_id', $companyId)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }
}
