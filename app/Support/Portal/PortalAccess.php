<?php

namespace App\Support\Portal;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\PortalInvitation;
use App\Models\User;
use App\Notifications\PortalInvite;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Decides which employees can sign in, and gives them a login.
 */
final class PortalAccess
{
    /** How long an invitation link works, in days. */
    public const int LINK_DAYS = 7;

    /**
     * Determine if the latest migration has been run. The owner's pages also
     * work before that.
     */
    public static function isReady(): bool
    {
        return once(fn (): bool => Schema::hasTable('portal_invitations'));
    }

    /**
     * Determine if an employee login may be used now. Checked on every request.
     */
    public static function allows(User $user): bool
    {
        if (! $user->isEmployee() || $user->portal_disabled_at !== null) {
            return false;
        }

        $employee = $user->employee;

        return $employee !== null
            && $employee->company_id === $user->company_id
            && ! $employee->status->hasLeft();
    }

    public static function login(Employee $employee): ?User
    {
        return User::query()->where('employee_id', $employee->id)->first();
    }

    /**
     * Describe the access of an employee for the owner. Null until the latest
     * migration has been run.
     *
     * @return array{state: string, email: string|null, expires_on: string|null, contact_email: string|null}|null
     */
    public static function summary(Employee $employee): ?array
    {
        if (! self::isReady()) {
            return null;
        }

        $login = self::login($employee);
        $invitation = $login === null ? self::invitation($employee) : null;

        return [
            'state' => match (true) {
                $employee->status->hasLeft() => 'left',
                $login !== null => $login->portal_disabled_at === null ? 'active' : 'disabled',
                $invitation === null => 'none',
                default => $invitation->expires_at->isPast() ? 'expired' : 'invited',
            },
            'email' => $login?->email,
            'expires_on' => $invitation?->expires_at->timezone(PayPeriods::TIMEZONE)->toDateString(),
            'contact_email' => self::canSendMail() ? $employee->email : null,
        ];
    }

    /**
     * Make a new link and drop the previous one. Null when the employee left
     * or already has a login.
     */
    public static function invite(Employee $employee, User $by): ?string
    {
        $token = Str::random(64);

        $isMade = DB::transaction(function () use ($employee, $by, $token): bool {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($employee->status->hasLeft() || self::login($employee) !== null) {
                return false;
            }

            PortalInvitation::query()->updateOrCreate(['employee_id' => $employee->id], [
                'company_id' => $employee->company_id,
                'token_hash' => self::hash($token),
                'expires_at' => now()->addDays(self::LINK_DAYS),
                'created_by' => $by->id,
            ]);
            Audit::record(AuditModule::Portal, AuditAction::Invited, "Made a portal invitation for {$employee->fullName()}.", $employee, user: $by);

            return true;
        });

        return $isMade ? route('portal.invite.show', $token) : null;
    }

    /**
     * Send the link to the contact email. False when it could not be sent.
     */
    public static function send(Employee $employee, string $link): bool
    {
        if ($employee->email === null || ! self::canSendMail()) {
            return false;
        }

        try {
            Notification::route('mail', $employee->email)->notifyNow(new PortalInvite($employee->company->name, $link));

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public static function revoke(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            if (self::deleteInvitation($employee)) {
                Audit::record(AuditModule::Portal, AuditAction::Cancelled, "Cancelled the portal invitation for {$employee->fullName()}.", $employee);
            }
        });
    }

    public static function setEnabled(Employee $employee, bool $isEnabled): void
    {
        DB::transaction(function () use ($employee, $isEnabled): void {
            $login = self::login($employee);

            if ($login === null || ($login->portal_disabled_at === null) === $isEnabled) {
                return;
            }

            $login->forceFill(['portal_disabled_at' => $isEnabled ? null : now()])->save();
            Audit::record(
                AuditModule::Portal, AuditAction::Changed,
                'Turned portal access '.($isEnabled ? 'on' : 'off')." for {$employee->fullName()}.", $employee,
            );
        });
    }

    /**
     * Delete the login at the owner's request. The employee record stays.
     */
    public static function removeLogin(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            if (self::login($employee) !== null) {
                self::forget($employee);
                Audit::record(AuditModule::Portal, AuditAction::Deleted, "Removed the portal login of {$employee->fullName()}.", $employee);
            }
        });
    }

    /**
     * Drop the login and any open link of an employee who is being deleted.
     */
    public static function forget(Employee $employee): void
    {
        if (! self::isReady()) {
            return;
        }

        self::deleteInvitation($employee);
        self::login($employee)?->delete();
    }

    /**
     * Find the invitation of a link that still works.
     */
    public static function find(string $token): ?PortalInvitation
    {
        if (! self::isReady()) {
            return null;
        }

        $invitation = PortalInvitation::query()->where('token_hash', self::hash($token))->where('expires_at', '>', now())->first();

        return $invitation === null || $invitation->employee === null || $invitation->employee->status->hasLeft()
            ? null
            : $invitation;
    }

    /**
     * Use a link once. Null when it stopped working in the meantime.
     *
     * @throws UniqueConstraintViolationException when the email was taken in the meantime
     */
    public static function accept(string $token, string $email, #[\SensitiveParameter] string $password): ?User
    {
        return DB::transaction(function () use ($token, $email, $password): ?User {
            $found = self::find($token);

            if ($found === null) {
                return null;
            }

            // The same order of locks as invite(). Checked again after it.
            Employee::query()->lockForUpdate()->find($found->employee_id);
            $invitation = PortalInvitation::query()->whereKey($found->id)
                ->where('token_hash', self::hash($token))->lockForUpdate()->first();
            $employee = Employee::query()->find($found->employee_id);

            if ($invitation === null || $employee === null || $employee->status->hasLeft() || self::login($employee) !== null) {
                return null;
            }

            $user = new User(['name' => $employee->fullName(), 'email' => $email, 'password' => $password]);
            $user->forceFill([
                'role' => UserRole::Employee,
                'company_id' => $employee->company_id,
                'employee_id' => $employee->id,
            ])->save();
            $invitation->delete();
            Audit::record(
                AuditModule::Portal, AuditAction::Added,
                "Set up the portal login of {$employee->fullName()} from an invitation.", $employee, user: $user,
            );

            return $user;
        });
    }

    /**
     * Determine if mail leaves this computer. The log and array mailers keep it.
     */
    private static function canSendMail(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    private static function invitation(Employee $employee): ?PortalInvitation
    {
        return PortalInvitation::query()->where('employee_id', $employee->id)->first();
    }

    private static function deleteInvitation(Employee $employee): bool
    {
        return PortalInvitation::query()->where('employee_id', $employee->id)->delete() > 0;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
