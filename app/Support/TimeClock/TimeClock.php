<?php

namespace App\Support\TimeClock;

use App\Enums\OutsideRule;
use App\Models\Company;
use App\Models\Employee;
use App\Models\TimeClockSetting;
use App\Models\WorkSite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The company's time clock settings.
 */
final class TimeClock
{
    public const int DEFAULT_RADIUS = 150;

    /**
     * Determine if the latest migration has been run. Every page also works
     * before that.
     */
    public static function isReady(): bool
    {
        return once(fn (): bool => Schema::hasTable('clock_punches'));
    }

    public static function setting(Company $company): ?TimeClockSetting
    {
        return self::isReady() ? $company->hasOne(TimeClockSetting::class)->first() : null;
    }

    /**
     * Get the settings when employees may time in now.
     */
    public static function active(Company $company): ?TimeClockSetting
    {
        $setting = self::setting($company);

        return $setting?->is_enabled === true ? $setting : null;
    }

    /**
     * @return Collection<int, WorkSite>
     */
    public static function sites(Company $company): Collection
    {
        return $company->hasMany(WorkSite::class)->orderBy('id')->get();
    }

    /**
     * Get what the setup page starts with, before anything is saved. Only the
     * pin on the map is left to the owner.
     *
     * @return array{is_enabled: bool, outside_rule: string, sites: list<array<string, mixed>>, networks: list<string>}
     */
    public static function defaults(): array
    {
        return [
            'is_enabled' => true,
            'outside_rule' => OutsideRule::Flag->value,
            'sites' => [[
                'id' => null, 'name' => 'Main office', 'latitude' => null, 'longitude' => null, 'radius_m' => self::DEFAULT_RADIUS,
            ]],
            'networks' => [],
        ];
    }

    /**
     * Get what the portal home needs to show the buttons. Null when the
     * company does not use the time clock.
     *
     * @return array<string, mixed>|null
     */
    public static function forPortal(Employee $employee): ?array
    {
        $setting = self::active($employee->company);

        if ($setting === null) {
            return null;
        }

        $phone = ClockPhones::of($employee);

        return [
            'phone' => $phone === null ? null : ['name' => $phone->name, 'isUsable' => $phone->passkey_id !== null],
            'blocksOutside' => $setting->outside_rule === OutsideRule::Block,
            'company' => $employee->company->name,
            ...PunchClock::state($employee),
        ];
    }
}
