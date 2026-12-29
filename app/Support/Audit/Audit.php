<?php

namespace App\Support\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Writes the audit log. Call it inside the transaction of the change, so that
 * a change that is rolled back leaves no entry.
 */
final class Audit
{
    private static int $quiet = 0;

    /**
     * Add an entry.
     *
     * The description and changes are shown as they are, so never put pay,
     * government or bank numbers, passwords, tokens or leave reasons in them.
     *
     * @param  string  $description  A full sentence without the user, such as "Approved payroll for 1 to 15 Dec 2026."
     * @param  Model|null  $subject  The record it is about. Its company is used when it has one.
     * @param  list<array{label: string, old?: string|null, new?: string|null}>  $changes  Leave out old and new to say only that a field changed
     * @param  User|null  $user  The signed-in user by default
     */
    public static function record(
        AuditModule $module,
        AuditAction $action,
        string $description,
        ?Model $subject = null,
        array $changes = [],
        ?User $user = null,
    ): void {
        $user ??= Auth::user();
        $companyId = $subject instanceof Company
            ? $subject->id
            : ($subject?->getAttributes()['company_id'] ?? $user?->company_id);

        self::write($companyId, $user?->id, $user->name ?? 'System', $module, $action, $description, $subject, $changes);
    }

    /**
     * Note a failed sign-in to an account. Whoever tried is not known.
     */
    public static function failedSignIn(User $account, string $description): void
    {
        self::write($account->company_id, null, 'Not signed in', AuditModule::Account, AuditAction::SignInFailed, $description);
    }

    /**
     * Run a bulk change without its separate entries. Add one entry with the
     * count afterwards, in the same transaction.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult
     */
    public static function quietly(Closure $change): mixed
    {
        self::$quiet++;

        try {
            return $change();
        } finally {
            self::$quiet--;
        }
    }

    /**
     * Determine if the migration has been run. Until then nothing is logged
     * and everything else keeps working.
     */
    public static function isReady(): bool
    {
        return once(fn (): bool => Schema::hasTable('audit_logs'));
    }

    /**
     * "1 employee" or "12 employees".
     */
    public static function count(int $count, string $one, ?string $many = null): string
    {
        return $count.' '.($count === 1 ? $one : ($many ?? $one.'s'));
    }

    /**
     * @param  list<array{label: string, old?: string|null, new?: string|null}>  $changes
     */
    private static function write(
        ?int $companyId,
        ?int $userId,
        string $userName,
        AuditModule $module,
        AuditAction $action,
        string $description,
        ?Model $subject = null,
        array $changes = [],
    ): void {
        // Someone who has not set up a company yet has no log.
        if (self::$quiet > 0 || $companyId === null || ! self::isReady()) {
            return;
        }

        AuditLog::query()->create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'user_name' => $userName,
            'module' => $module,
            'action' => $action,
            'description' => Str::limit($description, 490),
            'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'ip_address' => request()->ip(),
        ]);
    }
}
