<?php

namespace App\Support\Leave;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\HalfDay;
use App\Enums\LeaveBasis;
use App\Enums\LeaveStatus;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Files leave requests and decides on them.
 */
final class LeaveDesk
{
    /** The longest period of one request, in days. */
    public const int MAX_SPAN = 366;

    /**
     * Check a new request. The form shows this before saving, and saving runs
     * it again.
     */
    public static function check(Company $company, Employee $employee, LeaveType $type, string $start, string $end, ?HalfDay $half = null): LeaveCheck
    {
        $errors = [];

        if (CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) >= self::MAX_SPAN) {
            return new LeaveCheck(null, ['end_date' => 'One request can cover up to '.self::MAX_SPAN.' days. File the rest separately.']);
        }

        $errors += self::employmentErrors($employee, $start, $end);

        if ($half !== null && $start !== $end) {
            $errors['half_day'] = 'A half day needs the same start and end date.';
        }

        $overlap = $employee->leaveRequests()->holding()->during($start, $end)->with('leaveType')->get()
            // A morning and an afternoon fit on the same day.
            ->first(fn (LeaveRequest $other) => $half === null || $other->half_day === null || $other->half_day === $half);

        if ($overlap !== null) {
            $errors['start_date'] ??= sprintf(
                'There is already %s %s request for %s (%s).',
                $overlap->status === LeaveStatus::Approved ? 'an' : 'a',
                mb_strtolower($overlap->status->label()),
                self::period($overlap->start_date, $overlap->end_date),
                $overlap->leaveType->name,
            );
        }

        $closed = LeaveYears::closedAmong($company, [(int) substr($start, 0, 4), (int) substr($end, 0, 4)]);

        if ($closed !== null) {
            $errors['start_date'] ??= "Leave for {$closed} is closed and can no longer change.";
        }

        $count = LeaveDayCounter::count($company, $employee, $type, $start, $end, $half);

        if ($count->total() <= 0) {
            $errors['start_date'] ??= 'These dates are all rest days or holidays, so no leave is needed.';
        }

        return self::againstLimit($company, $employee, $type, $count, $errors);
    }

    /**
     * Check a pending request again, against what is approved by now.
     */
    public static function recheck(LeaveRequest $request): LeaveCheck
    {
        $days = $request->requestDays()->orderBy('date')->pluck('days', 'date')->map(fn ($day) => (float) $day)->all();
        $errors = self::employmentErrors($request->employee, $request->start_date, $request->end_date);

        return self::againstLimit(
            $request->company, $request->employee, $request->leaveType, new LeaveCount($days, []), $errors, $request->id,
        );
    }

    /**
     * @param  array{start_date: string, end_date: string, reason: string|null}  $details
     * @param  array{path: string, name: string}|null  $attachment
     */
    public static function file(
        Company $company,
        Employee $employee,
        LeaveType $type,
        array $details,
        ?HalfDay $half,
        ?array $attachment,
        User $user,
    ): LeaveRequest {
        return LeaveYears::change($company, function () use ($company, $employee, $type, $details, $half, $attachment, $user) {
            $check = self::check($company, $employee->refresh(), $type, $details['start_date'], $details['end_date'], $half);

            if ($check->errors !== [] || $check->count === null) {
                throw ValidationException::withMessages($check->errors);
            }

            $request = new LeaveRequest([
                ...$details,
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'leave_type_id' => $type->id,
                'half_day' => $half,
                'days' => $check->count->total(),
                'is_paid' => $type->is_paid,
                'filed_by' => $user->id,
            ]);
            $request->forceFill([
                'attachment_path' => $attachment['path'] ?? null,
                'attachment_name' => $attachment['name'] ?? null,
            ])->save();

            $request->requestDays()->createMany(array_map(
                fn (string $date, float $days) => ['date' => $date, 'days' => $days],
                array_keys($check->count->days),
                $check->count->days,
            ));
            self::log($request, AuditAction::Filed);

            return $request;
        });
    }

    /**
     * @param  bool  $pastLimit  The owner confirmed to go past the balance
     */
    public static function approve(LeaveRequest $request, User $user, bool $pastLimit = false): LeaveRequest
    {
        return self::decide($request, LeaveStatus::Approved, $user, null, function (LeaveRequest $request) use ($pastLimit) {
            $check = self::recheck($request);

            if ($check->errors !== []) {
                throw ValidationException::withMessages(['status' => array_values($check->errors)[0]]);
            }

            if ($check->overLimit !== [] && ! $pastLimit) {
                throw ValidationException::withMessages(['past_limit' => implode(' ', $check->overLimit).' Confirm to approve it anyway.']);
            }

            $request->is_over_balance = $check->overLimit !== [];
        });
    }

    public static function decline(LeaveRequest $request, User $user, string $reason): LeaveRequest
    {
        return self::decide($request, LeaveStatus::Declined, $user, $reason);
    }

    /**
     * @param  bool  $onlyPending  Refuse once the request is approved, for employees who cancel their own
     */
    public static function cancel(LeaveRequest $request, User $user, ?string $reason, bool $onlyPending = false): LeaveRequest
    {
        return self::decide($request, LeaveStatus::Cancelled, $user, $reason, function (LeaveRequest $request) use ($onlyPending) {
            if ($onlyPending && $request->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'This request is already '.$request->status->value.'.']);
            }
        });
    }

    /**
     * Change the status once. Approved leave can still be cancelled.
     *
     * @param  (callable(LeaveRequest): void)|null  $before
     */
    private static function decide(LeaveRequest $request, LeaveStatus $status, User $user, ?string $note, ?callable $before = null): LeaveRequest
    {
        return LeaveYears::change($request->company, function () use ($request, $status, $user, $note, $before) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $from = $status === LeaveStatus::Cancelled ? LeaveStatus::HOLDING : [LeaveStatus::Pending];

            if (! in_array($request->status, $from, true)) {
                throw ValidationException::withMessages(['status' => 'This request is already '.$request->status->value.'.']);
            }

            foreach (range((int) substr($request->start_date, 0, 4), (int) substr($request->end_date, 0, 4)) as $year) {
                LeaveYears::ensureOpen($request->company, $year, 'status');
            }

            if ($before !== null) {
                $before($request);
            }

            $request->forceFill([
                'status' => $status,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();
            self::log($request, match ($status) {
                LeaveStatus::Approved => AuditAction::Approved,
                LeaveStatus::Declined => AuditAction::Declined,
                LeaveStatus::Cancelled => AuditAction::Cancelled,
                LeaveStatus::Pending => AuditAction::Reopened,
            });

            return $request;
        });
    }

    /**
     * @return array<string, string>
     */
    private static function employmentErrors(Employee $employee, string $start, string $end): array
    {
        $errors = [];

        if ($employee->trashed()) {
            $errors['employee_id'] = 'This employee was deleted.';
        }

        if ($start < $employee->date_hired->toDateString()) {
            $errors['start_date'] = "{$employee->first_name} was hired on {$employee->date_hired->format('M j, Y')}.";
        }

        if ($employee->end_date !== null && $end > $employee->end_date->toDateString()) {
            $errors['end_date'] = "The last day of {$employee->first_name} is {$employee->end_date->format('M j, Y')}.";
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $errors
     * @param  int|null  $approving  The request being approved
     */
    private static function againstLimit(
        Company $company,
        Employee $employee,
        LeaveType $type,
        LeaveCount $count,
        array $errors,
        ?int $approving = null,
    ): LeaveCheck {
        $over = [];
        $balances = [];
        $limit = (float) $type->days_per_year;

        if ($type->basis() === LeaveBasis::Event && $limit > 0 && $count->total() > $limit) {
            $over[] = sprintf('%s gives %s each time, and this request has %s.', $type->name, self::days($limit), self::days($count->total()));
        }

        if ($type->basis() === LeaveBasis::Yearly) {
            foreach ($count->byYear() as $year => $days) {
                $balance = LeaveBalances::forYear($company, $year, [$employee->id], $approving)[$employee->id][$type->id]
                    ?? new BalanceSummary($year);
                $short = $balance->shortBy($days, countPending: $approving === null);
                $requested = array_sum($days);
                // Leave waiting for approval only has a claim while filing.
                $available = $balance->available() + ($approving === null ? 0 : $balance->pending);

                $balances[] = [
                    'year' => $year,
                    'days' => $requested,
                    'available' => $available,
                    'after' => $short > 0 ? -$short : $available - $requested,
                    'is_set_up' => $balance->isSetUp(),
                ];

                if ($short > 0) {
                    $over[] = $balance->total() == 0 && ! $balance->isSetUp()
                        ? "There is no {$type->name} balance for {$year} yet."
                        : sprintf('This is %s more than the %s balance for %d.', self::days($short), $type->name, $year);
                }
            }
        }

        return new LeaveCheck($count, $errors, $over, $balances);
    }

    /**
     * The type of leave can be private, so the audit log leaves it out.
     */
    private static function log(LeaveRequest $request, AuditAction $action): void
    {
        Audit::record(
            AuditModule::Leave,
            $action,
            "{$action->label()} leave for {$request->employee->fullName()}, ".self::period($request->start_date, $request->end_date)
                .' ('.self::days((float) $request->days).').',
            $request,
        );
    }

    public static function days(float $days): string
    {
        return $days + 0 .($days === 1.0 ? ' day' : ' days');
    }

    private static function period(string $start, string $end): string
    {
        $start = CarbonImmutable::parse($start);
        $end = CarbonImmutable::parse($end);

        return $start->equalTo($end) ? $start->format('M j, Y') : $start->format('M j').' to '.$end->format('M j, Y');
    }
}
