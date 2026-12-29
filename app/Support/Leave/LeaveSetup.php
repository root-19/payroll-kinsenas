<?php

namespace App\Support\Leave;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Enums\LeaveBasis;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveAdjustment;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Gives employees their days for a year. The owner reviews the proposal first;
 * nothing is added without that.
 */
final class LeaveSetup
{
    /**
     * @return Collection<int, LeaveType>
     */
    public static function types(Company $company): Collection
    {
        return $company->leaveTypes()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (LeaveType $type) => $type->basis() === LeaveBasis::Yearly)
            ->values()->toBase();
    }

    /**
     * Propose the days for everyone who has no balance for the year yet.
     *
     * @return list<array{employee_id: int, leave_type_id: int, name: string, days: float, reason: string, check: string|null, selected: bool}>
     */
    public static function proposals(Company $company, int $year): array
    {
        $types = self::types($company);
        $done = $company->leaveBalances()->where('year', $year)->whereNotNull('entitlement')
            ->get(['employee_id', 'leave_type_id'])
            ->mapWithKeys(fn (LeaveBalance $balance) => ["{$balance->employee_id}:{$balance->leave_type_id}" => true]);

        $rows = [];

        foreach (self::employees($company, $year) as $employee) {
            foreach ($types as $type) {
                if (! $done->has("{$employee->id}:{$type->id}")) {
                    $proposal = LeavePolicy::propose($employee, $type, $year);
                    $rows[] = [
                        'employee_id' => $employee->id,
                        'leave_type_id' => $type->id,
                        'name' => $employee->listName(),
                        ...$proposal,
                        // Only solo parents get this one (RA 11861), and the
                        // app does not know who they are.
                        'selected' => $proposal['days'] > 0 && $type->law() !== 'solo-parent',
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * Save the reviewed rows. Balances that exist are left alone, so sending
     * the same review twice adds nothing.
     *
     * @param  list<array{employee_id: int, leave_type_id: int, days: float}>  $rows
     * @return int The number of balances added
     */
    public static function save(Company $company, int $year, array $rows): int
    {
        return LeaveYears::change($company, function () use ($company, $year, $rows) {
            LeaveYears::ensureOpen($company, $year, 'year');

            $employees = self::employees($company, $year)->pluck('id')->flip();
            $types = self::types($company)->pluck('id')->flip();
            $held = $company->leaveBalances()->where('year', $year)->get()
                ->keyBy(fn (LeaveBalance $balance) => "{$balance->employee_id}:{$balance->leave_type_id}");
            $added = 0;

            foreach ($rows as $row) {
                if (! $employees->has($row['employee_id']) || ! $types->has($row['leave_type_id'])) {
                    throw ValidationException::withMessages(['rows' => 'The list has changed. Reload the page and try again.']);
                }

                $key = "{$row['employee_id']}:{$row['leave_type_id']}";
                $balance = $held->get($key) ?? new LeaveBalance([
                    'company_id' => $company->id,
                    'employee_id' => $row['employee_id'],
                    'leave_type_id' => $row['leave_type_id'],
                    'year' => $year,
                ]);

                if ($balance->entitlement !== null) {
                    continue;
                }

                $balance->fill(['entitlement' => (string) $row['days']])->save();
                $held->put($key, $balance);
                $added++;
            }

            if ($added > 0) {
                Audit::record(AuditModule::Leave, AuditAction::Added, 'Set up '.Audit::count($added, 'leave balance')." for {$year}.");
            }

            return $added;
        });
    }

    /**
     * Add or take days by hand.
     */
    public static function adjust(Employee $employee, LeaveType $type, int $year, float $days, string $reason, User $user): LeaveAdjustment
    {
        $company = $employee->company;

        return LeaveYears::change($company, function () use ($company, $employee, $type, $year, $days, $reason, $user) {
            LeaveYears::ensureOpen($company, $year, 'days');

            $summary = LeaveBalances::forYear($company, $year, [$employee->id])[$employee->id][$type->id] ?? new BalanceSummary($year);

            if ($summary->total() + $days < 0) {
                throw ValidationException::withMessages(['days' => 'Only '.LeaveDesk::days($summary->total()).' can be taken away.']);
            }

            $balance = LeaveBalance::query()->firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                ['company_id' => $company->id],
            );

            Audit::record(
                AuditModule::Leave,
                AuditAction::Changed,
                $days > 0
                    ? 'Added '.LeaveDesk::days($days)." to the {$year} leave balance of {$employee->fullName()}."
                    : 'Took '.LeaveDesk::days(-$days)." from the {$year} leave balance of {$employee->fullName()}.",
                $employee,
            );

            return $balance->adjustments()->create([
                'company_id' => $company->id,
                'days' => (string) $days,
                'reason' => $reason,
                'created_by' => $user->id,
            ]);
        });
    }

    /**
     * Get everyone who works, or worked, in the year.
     *
     * @return Collection<int, Employee>
     */
    private static function employees(Company $company, int $year): Collection
    {
        return $company->employees()
            ->whereNotIn('status', [EmployeeStatus::Resigned, EmployeeStatus::Terminated])
            ->where('date_hired', '<=', "{$year}-12-31")
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', "{$year}-01-01"))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get()->toBase();
    }
}
