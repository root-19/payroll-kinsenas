<?php

namespace App\Support\Leave;

use App\Enums\LeaveStatus;
use App\Models\Company;
use App\Models\LeaveAdjustment;
use App\Models\LeaveBalance;
use App\Models\LeaveRequestDay;
use Illuminate\Database\Query\JoinClause;

/**
 * Works out balances from what was given and what was requested.
 */
final class LeaveBalances
{
    /**
     * @param  list<int>|null  $employeeIds  Null for everyone
     * @param  int|null  $exceptRequest  Leave this request out
     * @return array<int, array<int, BalanceSummary>> By employee and leave type ID
     */
    public static function forYear(Company $company, int $year, ?array $employeeIds = null, ?int $exceptRequest = null): array
    {
        $balances = LeaveBalance::query()
            ->where('company_id', $company->id)
            ->where('year', $year)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->get();

        $adjusted = LeaveAdjustment::query()
            ->whereIn('leave_balance_id', $balances->modelKeys())
            ->groupBy('leave_balance_id')
            ->selectRaw('leave_balance_id, sum(days) as total')
            ->pluck('total', 'leave_balance_id');

        $usage = [];

        $rows = LeaveRequestDay::query()
            ->toBase()
            ->join('leave_requests', 'leave_requests.id', '=', 'leave_request_days.leave_request_id')
            ->leftJoin('leave_balances', fn (JoinClause $join) => $join
                ->on('leave_balances.employee_id', '=', 'leave_requests.employee_id')
                ->on('leave_balances.leave_type_id', '=', 'leave_requests.leave_type_id')
                ->where('leave_balances.year', $year))
            ->where('leave_requests.company_id', $company->id)
            ->whereIn('leave_requests.status', LeaveStatus::HOLDING)
            ->whereBetween('leave_request_days.date', ["{$year}-01-01", "{$year}-12-31"])
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('leave_requests.employee_id', $employeeIds))
            ->when($exceptRequest !== null, fn ($query) => $query->where('leave_requests.id', '!=', $exceptRequest))
            ->groupBy('leave_requests.employee_id', 'leave_requests.leave_type_id', 'leave_requests.status')
            ->selectRaw(
                'leave_requests.employee_id, leave_requests.leave_type_id, leave_requests.status, sum(leave_request_days.days) as total, '
                .'sum(case when leave_request_days.date <= leave_balances.carried_expires_on then leave_request_days.days else 0 end) as early',
            )
            ->get();

        foreach ($rows as $row) {
            $usage[$row->employee_id][$row->leave_type_id][$row->status] = [(float) $row->total, (float) $row->early];
        }

        $summaries = [];

        foreach ($balances as $balance) {
            $own = $usage[$balance->employee_id][$balance->leave_type_id] ?? [];
            unset($usage[$balance->employee_id][$balance->leave_type_id]);

            $summaries[$balance->employee_id][$balance->leave_type_id] = self::summary($year, $own, $balance, (float) ($adjusted[$balance->id] ?? 0));
        }

        // Leave taken before the balance was set up.
        foreach ($usage as $employeeId => $types) {
            foreach ($types as $typeId => $own) {
                $summaries[$employeeId][$typeId] = self::summary($year, $own);
            }
        }

        return $summaries;
    }

    /**
     * @param  array<string, array{float, float}>  $usage  Total and early days by status
     */
    private static function summary(int $year, array $usage, ?LeaveBalance $balance = null, float $adjusted = 0): BalanceSummary
    {
        [$used, $usedEarly] = $usage[LeaveStatus::Approved->value] ?? [0.0, 0.0];
        [$pending, $pendingEarly] = $usage[LeaveStatus::Pending->value] ?? [0.0, 0.0];

        return new BalanceSummary(
            year: $year,
            id: $balance?->id,
            entitlement: $balance?->entitlement === null ? null : (float) $balance->entitlement,
            carried: (float) ($balance->carried_days ?? 0),
            carriedExpiresOn: $balance?->carried_expires_on,
            adjusted: $adjusted,
            used: $used,
            pending: $pending,
            usedEarly: $usedEarly,
            pendingEarly: $pendingEarly,
        );
    }
}
