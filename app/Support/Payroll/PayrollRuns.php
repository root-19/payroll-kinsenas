<?php

namespace App\Support\Payroll;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\Company;
use App\Models\LeaveYearClosingLine;
use App\Models\PayrollItem;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayrollRunEvent;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates payrolls and moves them from draft to paid. Every step runs in a
 * transaction that locks the company, so two people cannot approve the same
 * payroll or change it halfway.
 *
 * @phpstan-import-type Period from PayCalendar
 * @phpstan-import-type Computed from PayrollEngine
 */
final class PayrollRuns
{
    /**
     * @param  Period  $period
     */
    public static function create(Company $company, User $user, PayrollRunType $type, array $period, string $payday): PayrollRun
    {
        return DB::transaction(function () use ($company, $user, $type, $period, $payday): PayrollRun {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $schedule = $company->payrollSchedule;

            if ($schedule === null) {
                throw ValidationException::withMessages(['period' => 'Set your payroll schedule first.']);
            }

            $clash = $company->hasMany(PayrollRun::class)->where('type', $type)
                ->where('period_start', '<=', $period['end'])->where('period_end', '>=', $period['start'])
                ->exists();

            if ($clash) {
                throw ValidationException::withMessages([
                    'period' => $type === PayrollRunType::Regular
                        ? 'There is already a payroll for these dates.'
                        : 'There is already a 13th month payroll for this year.',
                ]);
            }

            $run = (new PayrollRun)->forceFill([
                'company_id' => $company->id, 'type' => $type, 'frequency' => $schedule->frequency,
                'period_start' => $period['start'], 'period_end' => $period['end'], 'payday' => $payday,
                'contribution_month' => $period['month'], 'month_position' => $period['position'],
                'month_periods' => $period['periods'], 'contribution_timing' => PayrollSetting::timingFor($company),
                'status' => PayrollStatus::Draft, 'includes_leave_cash' => true, 'unrecorded_as' => null,
            ]);
            $run->save();
            self::store($company, $run, PayrollEngine::compute($company, $run));
            self::log($run, $user, 'created');

            return $run;
        });
    }

    /**
     * Change a draft and work it out again. Manual adjustments stay.
     *
     * @param  (Closure(PayrollRun): mixed)|null  $change
     * @param  string|null  $what  What changed, for the audit log
     */
    public static function recompute(PayrollRun $run, ?Closure $change = null, ?string $what = null): void
    {
        self::step($run, [PayrollStatus::Draft], function (PayrollRun $run, Company $company) use ($change, $what): void {
            if ($change !== null) {
                $change($run);
            }

            // A draft follows the current setting. Approval fixes it.
            $run->contribution_timing = PayrollSetting::timingFor($company);
            $run->save();
            self::store($company, $run, PayrollEngine::compute($company, $run));
            Audit::record(
                AuditModule::Payroll, $what === null ? AuditAction::Calculated : AuditAction::Changed,
                ($what ?? 'Updated the figures of').' the '.self::name($run).'.', $run,
            );
        });
    }

    public static function submit(PayrollRun $run, User $user): void
    {
        self::step($run, [PayrollStatus::Draft], function (PayrollRun $run, Company $company) use ($user): void {
            self::check($run);
            self::checkFresh($company, $run);
            $run->forceFill(['status' => PayrollStatus::Submitted, 'submitted_at' => now()])->save();
            self::log($run, $user, 'submitted');
        });
    }

    /**
     * Send a submitted payroll back to draft.
     */
    public static function sendBack(PayrollRun $run, User $user, string $reason): void
    {
        self::step($run, [PayrollStatus::Submitted], function (PayrollRun $run) use ($user, $reason): void {
            $run->forceFill(['status' => PayrollStatus::Draft, 'submitted_at' => null])->save();
            self::log($run, $user, 'returned', $reason);
        });
    }

    public static function approve(PayrollRun $run, User $user): void
    {
        self::step($run, [PayrollStatus::Submitted], function (PayrollRun $run, Company $company) use ($user): void {
            self::check($run);
            self::checkFresh($company, $run);
            self::payLeaveCash($run);
            LoanLedger::deduct($run);
            $run->forceFill(['status' => PayrollStatus::Approved, 'approved_at' => now()])->save();
            self::fixYearToDate($company, $run);
            self::log($run, $user, 'approved');
        });
    }

    public static function pay(PayrollRun $run, User $user): void
    {
        self::step($run, [PayrollStatus::Approved], function (PayrollRun $run) use ($user): void {
            $run->forceFill(['status' => PayrollStatus::Paid, 'paid_at' => now()])->save();
            self::log($run, $user, 'paid');
        });
    }

    /**
     * Open an approved payroll again. Loan deductions go back on the loans and
     * the payslips are hidden until it is approved again.
     */
    public static function reopen(PayrollRun $run, User $user, string $reason): void
    {
        self::step($run, PayrollStatus::locked(), function (PayrollRun $run, Company $company) use ($user, $reason): void {
            // Later payrolls build on this one: their loan balances, year to
            // date and contributions would no longer follow from it.
            $later = ApprovedPayroll::runs($company)->whereKeyNot($run->id)
                ->where(fn ($query) => $query->where('payday', '>', $run->payday)
                    ->orWhere(fn ($query) => $query->where('payday', $run->payday)->where('approved_at', '>', $run->approved_at)))
                ->exists();

            if ($later) {
                throw ValidationException::withMessages(['status' => 'A later payroll is already approved. Reopen that one first.']);
            }

            LoanLedger::restore($run, $reason);
            LeaveYearClosingLine::query()->where('company_id', $company->id)
                ->whereKey(self::closingLines($run))->update(['cash_paid_at' => null]);
            $run->items()->update(['year_to_date' => null]);
            $run->forceFill([
                'status' => PayrollStatus::Draft, 'submitted_at' => null, 'approved_at' => null, 'paid_at' => null,
            ])->save();
            self::log($run, $user, 'reopened', $reason);
        });
    }

    public static function delete(PayrollRun $run): void
    {
        self::step($run, [PayrollStatus::Draft], function (PayrollRun $run): void {
            if (self::wasApproved($run)) {
                throw ValidationException::withMessages(['status' => 'This payroll was approved before, so its record has to stay.']);
            }

            $run->delete();
            Audit::record(AuditModule::Payroll, AuditAction::Deleted, 'Deleted the draft '.self::name($run).'.', $run);
        }, refresh: false);
    }

    public static function wasApproved(PayrollRun $run): bool
    {
        return $run->events()->where('event', 'approved')->exists();
    }

    /**
     * Run a step on the current state of the payroll, one at a time.
     *
     * @param  list<PayrollStatus>  $from  Statuses the step can start from
     * @param  Closure(PayrollRun, Company): void  $step
     */
    private static function step(PayrollRun $run, array $from, Closure $step, bool $refresh = true): void
    {
        DB::transaction(function () use ($run, $from, $step): void {
            $company = Company::query()->lockForUpdate()->findOrFail($run->company_id);
            $current = PayrollRun::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($run->id);

            if (! in_array($current->status, $from, true)) {
                throw ValidationException::withMessages([
                    'status' => 'This payroll has changed to "'.$current->status->label().'". Reload the page to see it.',
                ]);
            }

            $step($current, $company);
        });

        if ($refresh) {
            $run->refresh();
        }
    }

    private static function check(PayrollRun $run): void
    {
        $problem = match (true) {
            $run->headcount === 0 => 'There is nobody to pay in this payroll.',
            $run->unrecorded_days > 0 && $run->unrecorded_as === null => 'Choose how to count the days without attendance first.',
            $run->negative_count > 0 => 'Someone\'s deductions are more than their pay. Leave a deduction for a later payroll first.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['status' => $problem]);
        }
    }

    /**
     * Refuse figures that no longer match attendance, leave, loans or rates.
     */
    private static function checkFresh(Company $company, PayrollRun $run): void
    {
        if (self::fingerprint(PayrollEngine::compute($company, $run)) !== $run->fingerprint) {
            throw ValidationException::withMessages([
                'status' => $run->status === PayrollStatus::Draft
                    ? 'Something changed since this payroll was worked out. Update the figures and check them again.'
                    : 'Something changed since this payroll was submitted. Send it back, update the figures and submit it again.',
            ]);
        }
    }

    /**
     * Replace the figures of a draft.
     *
     * @param  list<Computed>  $computed
     */
    private static function store(Company $company, PayrollRun $run, array $computed): void
    {
        $run->items()->delete();
        $lines = [];
        $now = now();
        $sum = fn (string $column): string => Money::sum(array_map(fn (array $row) => $row['columns'][$column], $computed));

        foreach ($computed as $row) {
            $item = (new PayrollItem)->forceFill([
                ...$row['columns'], 'company_id' => $company->id, 'payroll_run_id' => $run->id,
            ]);
            $item->save();

            foreach ($row['result']->lines as $sort => $line) {
                $lines[] = [
                    ...$line, 'company_id' => $company->id, 'payroll_item_id' => $item->id, 'sort' => $sort,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($lines, 200) as $chunk) {
            PayrollLine::query()->insert($chunk);
        }

        $run->forceFill([
            'headcount' => count($computed),
            'unrecorded_days' => array_sum(array_map(fn (array $row) => $row['columns']['unrecorded_days'], $computed)),
            'warning_count' => count(array_filter($computed, fn (array $row) => $row['columns']['warnings'] !== [])),
            'negative_count' => count(array_filter($computed, fn (array $row) => bccomp($row['columns']['net'], '0', 2) < 0)),
            'gross' => $sum('gross'),
            'deductions' => $sum('deductions'),
            'net' => $sum('net'),
            'employer_contributions' => Money::sum(array_map($sum, [
                'sss_employer', 'sss_ec', 'mpf_employer', 'philhealth_employer', 'pagibig_employer',
            ])),
            'fingerprint' => self::fingerprint($computed),
            'company_snapshot' => [
                'name' => $company->name,
                'trade_name' => $company->trade_name,
                'address' => implode(', ', array_filter([$company->address, $company->city, $company->province, $company->zip_code])),
            ],
            'computed_at' => $now,
        ])->save();
    }

    /**
     * @param  list<Computed>  $computed
     */
    private static function fingerprint(array $computed): string
    {
        return hash('sha256', (string) json_encode(array_map(
            fn (array $row) => [$row['columns'], $row['result']->lines], $computed,
        ), JSON_THROW_ON_ERROR));
    }

    private static function payLeaveCash(PayrollRun $run): void
    {
        $ids = self::closingLines($run);
        $paid = LeaveYearClosingLine::query()->where('company_id', $run->company_id)
            ->whereKey($ids)->whereNull('cash_paid_at')->update(['cash_paid_at' => now()]);

        if ($paid !== count($ids)) {
            throw ValidationException::withMessages(['status' => 'Some unused leave was already paid in cash. Send this payroll back and update the figures.']);
        }
    }

    /**
     * @return list<int>
     */
    private static function closingLines(PayrollRun $run): array
    {
        return array_map(intval(...), array_values(PayrollLine::query()->where('company_id', $run->company_id)
            ->whereIn('payroll_item_id', $run->items()->select('id'))
            ->whereNotNull('leave_year_closing_line_id')
            ->pluck('leave_year_closing_line_id')->all()));
    }

    private static function fixYearToDate(Company $company, PayrollRun $run): void
    {
        $totals = YearToDate::paidIn($company, (int) substr($run->payday, 0, 4));

        foreach ($run->items()->get() as $item) {
            $item->forceFill(['year_to_date' => $totals[(int) $item->employee_id] ?? []])->save();
        }
    }

    /**
     * Name a payroll in a sentence, such as "payroll for 1 to 15 Dec 2026".
     */
    public static function name(PayrollRun $run): string
    {
        $start = CarbonImmutable::parse($run->period_start);
        $end = CarbonImmutable::parse($run->period_end);

        return $run->type === PayrollRunType::ThirteenthMonth
            ? '13th month payroll for '.$run->year()
            : 'payroll for '.$start->format($start->isSameMonth($end) ? 'j' : 'j M').' to '.$end->format('j M Y');
    }

    /**
     * Note a step in the payroll's own history and in the audit log.
     */
    private static function log(PayrollRun $run, User $user, string $event, ?string $reason = null): void
    {
        (new PayrollRunEvent)->forceFill([
            'company_id' => $run->company_id, 'payroll_run_id' => $run->id, 'user_id' => $user->id,
            'user_name' => $user->name, 'event' => $event, 'reason' => $reason, 'net' => $run->net,
        ])->save();

        [$action, $verb] = match ($event) {
            'created' => [AuditAction::Added, 'Created the draft'],
            'submitted' => [AuditAction::Submitted, 'Submitted the'],
            'returned' => [AuditAction::Declined, 'Sent back the'],
            'approved' => [AuditAction::Approved, 'Approved the'],
            'paid' => [AuditAction::Paid, 'Marked as paid the'],
            default => [AuditAction::Reopened, 'Reopened the'],
        };
        Audit::record(AuditModule::Payroll, $action, $verb.' '.self::name($run).'.', $run, user: $user);
    }
}
