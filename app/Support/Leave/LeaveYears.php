<?php

namespace App\Support\Leave;

use App\Models\Company;
use App\Models\LeaveYearClosing;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps changes to leave in order, and closed years unchanged.
 */
final class LeaveYears
{
    /**
     * Run a change while no other leave change of the company can. Two
     * approvals at once would otherwise both see the same balance.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult
     */
    public static function change(Company $company, Closure $change): mixed
    {
        return DB::transaction(function () use ($company, $change) {
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            return $change();
        });
    }

    /**
     * @param  list<int>  $years
     */
    public static function closedAmong(Company $company, array $years): ?int
    {
        $year = LeaveYearClosing::query()
            ->where('company_id', $company->id)
            ->whereIn('year', $years)
            ->min('year');

        return $year === null ? null : (int) $year;
    }

    public static function ensureOpen(Company $company, int $year, string $field): void
    {
        if (self::closedAmong($company, [$year]) !== null) {
            throw ValidationException::withMessages([$field => "Leave for {$year} is closed and can no longer change."]);
        }
    }
}
