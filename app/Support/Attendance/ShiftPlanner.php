<?php

namespace App\Support\Attendance;

use App\Models\Company;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Assigns shifts, and looks up who works which shift on which day.
 */
final class ShiftPlanner
{
    /**
     * Give employees a shift for a period. Whatever they had planned in that
     * period makes room: earlier days keep their shift, and with an end date
     * the previous shift resumes after it.
     *
     * @param  list<int>  $employeeIds  Employees of the company
     */
    public static function assign(Company $company, array $employeeIds, WorkShift $shift, string $start, ?string $end = null): void
    {
        DB::transaction(function () use ($company, $employeeIds, $shift, $start, $end): void {
            // One change at a time, so that no overlap can slip in.
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            foreach (array_chunk($employeeIds, 500) as $ids) {
                self::makeRoom($company, $ids, $start, $end);

                foreach ($ids as $id) {
                    ShiftAssignment::query()->create([
                        'company_id' => $company->id, 'employee_id' => $id, 'work_shift_id' => $shift->id,
                        'starts_on' => $start, 'ends_on' => $end,
                    ]);
                }
            }
        });
    }

    /**
     * Give each employee their own shifts within a period, in place of what
     * was planned. As with assign(), the previous shift resumes after it.
     *
     * @param  array<int, list<array{work_shift_id: int, rest_days: list<int>, starts_on: string, ends_on: string}>>  $plans  By employee ID, of the company
     */
    public static function replace(Company $company, array $plans, string $start, string $end): void
    {
        DB::transaction(function () use ($company, $plans, $start, $end): void {
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            self::makeRoom($company, array_keys($plans), $start, $end);

            foreach ($plans as $id => $parts) {
                foreach ($parts as $part) {
                    ShiftAssignment::query()->create(['company_id' => $company->id, 'employee_id' => $id, ...$part]);
                }
            }
        });
    }

    /**
     * Clear a period: earlier days keep their shift, and what ran past the
     * end resumes on the day after it.
     *
     * @param  list<int>  $employeeIds
     */
    private static function makeRoom(Company $company, array $employeeIds, string $start, ?string $end): void
    {
        $dayBefore = CarbonImmutable::parse($start)->subDay()->toDateString();
        $dayAfter = $end === null ? null : CarbonImmutable::parse($end)->addDay()->toDateString();

        $planned = ShiftAssignment::query()
            ->where('company_id', $company->id)
            ->whereIn('employee_id', $employeeIds)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('starts_on', '<=', $end))
            ->get();

        foreach ($planned as $old) {
            $runsPast = $dayAfter !== null && ($old->ends_on === null || $old->ends_on >= $dayAfter);
            $rest = $runsPast ? $old->replicate()->fill(['starts_on' => $dayAfter]) : null;

            if ($old->starts_on < $start) {
                $old->update(['ends_on' => $dayBefore]);
            } else {
                $old->delete();
            }

            $rest?->save();
        }
    }

    /**
     * Get the assignments that touch a period, by employee, with their shifts.
     *
     * @param  iterable<int>  $employeeIds
     * @return Collection<int, Collection<int, ShiftAssignment>>
     */
    public static function during(Company $company, iterable $employeeIds, string $start, ?string $end = null): Collection
    {
        $assignments = ShiftAssignment::query()
            ->where('company_id', $company->id)
            ->whereIn('employee_id', $employeeIds)
            ->during($start, $end)
            ->with('workShift')
            ->orderBy('starts_on')
            ->get();
        $byEmployee = [];

        foreach ($assignments as $assignment) {
            $byEmployee[$assignment->employee_id][] = $assignment;
        }

        return collect($byEmployee)->map(fn (array $list) => collect($list));
    }

    /**
     * Pick the shift for a day from an employee's assignments. Its work days
     * are those of the employee, who may have their own rest days.
     *
     * @param  Collection<int, ShiftAssignment>|null  $assignments
     */
    public static function on(?Collection $assignments, string $date): ?WorkShift
    {
        return $assignments?->first(
            fn (ShiftAssignment $assignment) => $assignment->starts_on <= $date
                && ($assignment->ends_on === null || $assignment->ends_on >= $date),
        )?->shift();
    }
}
