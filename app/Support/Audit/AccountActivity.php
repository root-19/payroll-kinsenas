<?php

namespace App\Support\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/**
 * Writes sign-ins and security changes to the audit log.
 */
final class AccountActivity
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $event) => $this->record($event->user, AuditAction::SignedIn, 'Signed in.'));
        // The user is missing when the session had already ended.
        $events->listen(Logout::class, fn (Logout $event) => $this->record($event->user, AuditAction::SignedOut, 'Signed out.'));
        $events->listen(Failed::class, function (Failed $event): void {
            if ($event->user instanceof User) {
                Audit::failedSignIn($event->user, "Wrong password for the account of {$event->user->name}.");
            }
        });
        $events->listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $event): void {
            Audit::failedSignIn($event->user, "Wrong two-factor code for the account of {$event->user->name}.");
        });

        $events->listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $event) => $this
            ->record($event->user, AuditAction::Changed, 'Turned on two-factor authentication.'));
        $events->listen(TwoFactorAuthenticationDisabled::class, function (TwoFactorAuthenticationDisabled $event): void {
            // Also sent when a set-up that was never finished is cleared.
            if ($event->user->wasChanged('two_factor_confirmed_at')) {
                $this->record($event->user, AuditAction::Changed, 'Turned off two-factor authentication.');
            }
        });
        $events->listen(RecoveryCodesGenerated::class, fn (RecoveryCodesGenerated $event) => $this
            ->record($event->user, AuditAction::Changed, 'Made new two-factor recovery codes.'));
        $events->listen(PasskeyRegistered::class, fn (PasskeyRegistered $event) => $this
            ->record($event->user, AuditAction::Added, 'Added a passkey.'));
        $events->listen(PasskeyDeleted::class, fn (PasskeyDeleted $event) => $this
            ->record($event->user, AuditAction::Deleted, 'Deleted a passkey.'));
    }

    private function record(?Authenticatable $user, AuditAction $action, string $description): void
    {
        if ($user instanceof User) {
            Audit::record(AuditModule::Account, $action, $description, user: $user);
        }
    }
}
