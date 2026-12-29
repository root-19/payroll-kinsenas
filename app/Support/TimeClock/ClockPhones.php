<?php

namespace App\Support\TimeClock;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Models\ClockPhone;
use App\Models\Employee;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Passkey;

/**
 * The phone each employee times in with. There is one at a time, and only the
 * owner can take it away, so that nobody can quietly switch to another phone.
 */
final class ClockPhones
{
    public static function of(Employee $employee): ?ClockPhone
    {
        return ClockPhone::query()->where('employee_id', $employee->id)->first();
    }

    /**
     * Save a phone. Null when the employee already has one.
     *
     * @param  Closure(): Passkey  $store  Checks and saves the passkey
     */
    public static function register(Employee $employee, User $user, string $name, CarbonInterface $agreedAt, Closure $store): ?ClockPhone
    {
        return DB::transaction(function () use ($employee, $user, $name, $agreedAt, $store): ?ClockPhone {
            // Two registrations at the same time wait for each other.
            Employee::query()->lockForUpdate()->findOrFail($employee->id);

            if (self::of($employee) !== null) {
                return null;
            }

            $passkey = Audit::quietly($store);
            $phone = ClockPhone::query()->create([
                'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'user_id' => $user->id,
                'passkey_id' => $passkey->id, 'name' => $name, 'agreed_at' => $agreedAt,
            ]);
            Audit::record(
                AuditModule::Portal, AuditAction::Added,
                "Registered a phone for the time clock ({$name}) and agreed to the location notice.", $employee, user: $user,
            );

            return $phone;
        });
    }

    /**
     * Take the phone away, together with its passkey. False without a phone.
     */
    public static function remove(Employee $employee): bool
    {
        return DB::transaction(function () use ($employee): bool {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $phone = self::of($employee);

            if ($phone === null) {
                return false;
            }

            $phone->delete();
            $login = User::query()->find($phone->user_id);

            if ($phone->passkey !== null && $login !== null) {
                Audit::quietly(fn () => app(DeletePasskey::class)($login, $phone->passkey));
            }

            Audit::record(
                AuditModule::Portal, AuditAction::Deleted,
                "Removed the time clock phone of {$employee->fullName()} ({$phone->name}).", $employee,
            );

            return true;
        });
    }

    /**
     * Describe the phone for the owner. Null until the migration has been run.
     *
     * @return array{phone: array{name: string, added_on: string, isUsable: bool}|null, isOn: bool}|null
     */
    public static function summary(Employee $employee): ?array
    {
        if (! TimeClock::isReady()) {
            return null;
        }

        $phone = self::of($employee);

        return [
            'phone' => $phone === null ? null : [
                'name' => $phone->name,
                'added_on' => $phone->created_at->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'isUsable' => $phone->passkey_id !== null,
            ],
            'isOn' => TimeClock::active($employee->company) !== null,
        ];
    }

    /**
     * Name a phone after what the browser says it is.
     */
    public static function nameFrom(?string $userAgent): string
    {
        $agent = (string) $userAgent;

        return match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android phone',
            str_contains($agent, 'Windows') => 'Windows computer',
            str_contains($agent, 'Macintosh') => 'Mac',
            default => 'Phone',
        };
    }
}
