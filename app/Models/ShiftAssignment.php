<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * The shift an employee works in a period. Periods of one employee never
 * overlap: App\Support\Attendance\ShiftPlanner makes room for new ones.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $work_shift_id
 * @property list<int>|null $rest_days ISO weekdays. Null follows the shift's work days
 * @property string $starts_on Y-m-d
 * @property string|null $ends_on Y-m-d
 * @property-read WorkShift $workShift
 * @property-read Employee $employee
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['company_id', 'employee_id', 'work_shift_id', 'rest_days', 'starts_on', 'ends_on'])]
class ShiftAssignment extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rest_days' => 'array'];
    }

    /**
     * Determine if the migration that lets an assignment have its own rest
     * days has been run.
     */
    public static function canHaveRestDays(): bool
    {
        return once(fn (): bool => Schema::hasColumn('shift_assignments', 'rest_days'));
    }

    /**
     * Get the shift as this person works it: with their own rest days when
     * they have them. It is a copy, only for reading.
     */
    public function shift(): WorkShift
    {
        /** @var list<int>|null $restDays */
        $restDays = array_key_exists('rest_days', $this->getAttributes()) ? $this->rest_days : null;

        if ($restDays === null) {
            return $this->workShift;
        }

        $shift = clone $this->workShift;
        $shift->work_days = array_values(array_diff(range(1, 7), $restDays));

        return $shift;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<WorkShift, $this>
     */
    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class);
    }

    /**
     * Keep the assignments that touch a period. Leave out the end for one day.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeDuring(Builder $query, string $start, ?string $end = null): void
    {
        $query->where('starts_on', '<=', $end ?? $start)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $start));
    }
}
