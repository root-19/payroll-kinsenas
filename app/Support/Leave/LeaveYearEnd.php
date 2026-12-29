<?php

namespace App\Support\Leave;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\LeaveBasis;
use App\Enums\LeaveStatus;
use App\Enums\UnusedLeave;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\LeaveYearClosing;
use App\Models\LeaveYearClosingLine;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Closes a leave year: unused days are carried over, converted to cash or
 * forfeited. The owner starts it; nothing happens by itself on 1 January.
 *
 * Unused service incentive leave is commutable to cash at the end of the year
 * (Labor Code, Article 95; DOLE's 2024 Handbook).
 */
final class LeaveYearEnd
{
    /**
     * Get what stops a year from being closed. Null when nothing does.
     */
    public static function blocker(Company $company, int $year): ?string
    {
        if ($company->leaveYearClosings()->where('year', $year)->exists()) {
            return "Leave for {$year} is already closed.";
        }

        if ($year >= PayPeriods::today()->year) {
            return 'You can close '.$year.' from January 1, '.($year + 1).'.';
        }

        if ($company->leaveYearClosings()->where('year', '>', $year)->exists()) {
            return "A later year is already closed, so {$year} can no longer be closed.";
        }

        $pending = $company->leaveRequests()->where('status', LeaveStatus::Pending)
            ->during("{$year}-01-01", "{$year}-12-31")->count();

        return match (true) {
            $pending === 0 => null,
            $pending === 1 => "1 request for {$year} is still waiting for approval. Decide on it first.",
            default => "{$pending} requests for {$year} are still waiting for approval. Decide on them first.",
        };
    }

    /**
     * Get everyone's unused days with what the rules do with them.
     *
     * @return list<array{employee_id: int, leave_type_id: int, name: string, unused: float, carry: float, cash: float, policy: string, note: string|null}>
     */
    public static function review(Company $company, int $year): array
    {
        $types = $company->leaveTypes()->orderBy('name')->get()->filter(fn (LeaveType $type) => $type->basis() === LeaveBasis::Yearly);
        $summaries = LeaveBalances::forYear($company, $year);
        $rows = [];

        foreach ($company->employees()->whereIntegerInRaw('id', array_keys($summaries))->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get() as $employee) {
            foreach ($types as $type) {
                $summary = $summaries[$employee->id][$type->id] ?? null;
                // The year is over, so days waiting for approval no longer matter.
                $unused = $summary === null ? 0 : $summary->total() - $summary->expired() - $summary->used;

                if ($unused > 0) {
                    $rows[] = self::line($employee, $type, $unused);
                }
            }
        }

        return $rows;
    }

    /**
     * Close the year with the reviewed rows.
     *
     * @param  list<array{employee_id: int, leave_type_id: int, carry: float, cash: float}>  $rows
     */
    public static function close(Company $company, int $year, array $rows, User $user): LeaveYearClosing
    {
        return LeaveYears::change($company, function () use ($company, $year, $rows, $user) {
            $blocker = self::blocker($company, $year);

            if ($blocker !== null) {
                throw ValidationException::withMessages(['year' => $blocker]);
            }

            $review = self::review($company, $year);
            $reviewed = (new Collection($rows))->keyBy(fn (array $row) => "{$row['employee_id']}:{$row['leave_type_id']}");
            $expires = $company->leaveTypes()->pluck('carry_expires', 'id');

            if ($reviewed->count() !== count($review)) {
                self::changed();
            }

            $closing = $company->leaveYearClosings()->create(['year' => $year, 'closed_by' => $user->id]);

            foreach ($review as $line) {
                $row = $reviewed->get("{$line['employee_id']}:{$line['leave_type_id']}") ?? self::changed();
                $left = $line['unused'] - $row['carry'] - $row['cash'];

                if ($left < 0) {
                    throw ValidationException::withMessages(['rows' => "{$line['name']} has only ".LeaveDesk::days($line['unused']).' to carry over or convert.']);
                }

                $closing->lines()->create([
                    'company_id' => $company->id,
                    'employee_id' => $line['employee_id'],
                    'leave_type_id' => $line['leave_type_id'],
                    'unused_days' => $line['unused'],
                    'carried_days' => $row['carry'],
                    'cash_days' => $row['cash'],
                    'forfeited_days' => $left,
                    'policy' => $line['policy'],
                    'was_edited' => $row['carry'] !== $line['carry'] || $row['cash'] !== $line['cash'],
                ]);

                if ($row['carry'] > 0) {
                    $day = $expires[$line['leave_type_id']] ?? null;

                    LeaveBalance::query()->updateOrCreate(
                        ['employee_id' => $line['employee_id'], 'leave_type_id' => $line['leave_type_id'], 'year' => $year + 1],
                        [
                            'company_id' => $company->id,
                            'carried_days' => (string) $row['carry'],
                            'carried_expires_on' => $day === null ? null : ($year + 1).'-'.$day,
                        ],
                    );
                }
            }

            Audit::record(
                AuditModule::Leave, AuditAction::Closed,
                "Closed the leave year {$year} with ".Audit::count(count($review), 'balance').'.',
            );

            return $closing;
        });
    }

    /**
     * Get the days waiting to be paid in cash, for Payroll. Payroll works out
     * the amount and fills in cash_paid_at.
     *
     * @return Collection<int, LeaveYearClosingLine>
     */
    public static function unpaidCash(Company $company): Collection
    {
        return LeaveYearClosingLine::query()
            ->where('company_id', $company->id)
            ->where('cash_days', '>', 0)
            ->whereNull('cash_paid_at')
            ->with(['employee', 'leaveType:id,name', 'closing:id,year'])
            ->orderBy('id')
            ->get()->toBase();
    }

    /**
     * @return array{employee_id: int, leave_type_id: int, name: string, unused: float, carry: float, cash: float, policy: string, note: string|null}
     */
    private static function line(Employee $employee, LeaveType $type, float $unused): array
    {
        $policy = $type->unused_policy ?? UnusedLeave::Forfeit;
        $left = $employee->status->hasLeft();
        $note = null;

        if ($left) {
            $note = $employee->end_date === null ? 'Has left the company.' : "Left on {$employee->end_date->format('M j, Y')}.";
        }

        if ($type->law() === 'service-incentive' && $policy === UnusedLeave::Forfeit) {
            $note = trim("{$note} The law lets employees convert these days to cash.");
        }

        return [
            'employee_id' => $employee->id,
            'leave_type_id' => $type->id,
            'name' => $employee->listName(),
            'unused' => $unused,
            // There is no next year for someone who has left.
            'carry' => $policy === UnusedLeave::Carry && ! $left ? min($unused, (float) ($type->carry_max_days ?? $unused)) : 0.0,
            'cash' => $policy === UnusedLeave::Cash ? $unused : 0.0,
            'policy' => $policy->value,
            'note' => $note,
        ];
    }

    private static function changed(): never
    {
        throw ValidationException::withMessages(['rows' => 'Someone\'s days have changed. Reload the page and review them again.']);
    }
}
