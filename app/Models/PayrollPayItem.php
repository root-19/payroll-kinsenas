<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\PayItemKind;
use App\Enums\TaxTreatment;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An allowance or bonus, for every payroll or for one.
 *
 * @property int $id
 * @property int $employee_id
 * @property PayItemKind $kind
 * @property string $label
 * @property numeric-string $amount
 * @property TaxTreatment $tax_treatment
 * @property bool $is_recurring
 * @property string $starts_on Y-m-d
 * @property string|null $ends_on
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'kind', 'label', 'amount', 'tax_treatment', 'is_recurring', 'starts_on', 'ends_on'])]
class PayrollPayItem extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PayItemKind::class, 'amount' => 'decimal:2',
            'tax_treatment' => TaxTreatment::class, 'is_recurring' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * Keep the items paid in a period.
     *
     * @param  Builder<self>  $query
     */
    public function scopePaidIn(Builder $query, string $start, string $end): void
    {
        $query->where('starts_on', '<=', $end)->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('is_recurring', false)->where('starts_on', '>=', $start))
            ->orWhere(fn (Builder $query) => $query->where('is_recurring', true)
                ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $start))));
    }
}
