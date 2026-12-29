<?php

namespace App\Support\Presets;

/**
 * Starting pay ranges, meant to be edited. They are not market data.
 *
 * The lowest one starts above the Metro Manila minimum wage of December 2026:
 * PHP 755 a day (Wage Order NCR-28) x 313 days / 12 months = PHP 19,692.92.
 * https://www.sunstar.com.ph/manila/p60-minimum-wage-hike-takes-effect-in-metro-manila
 */
final class SalaryGradePresets
{
    public const string ENTRY = 'grade-entry';

    public const string SKILLED = 'grade-skilled';

    public const string SUPERVISOR = 'grade-supervisor';

    public const string MANAGER = 'grade-manager';

    public const string SENIOR = 'grade-senior';

    /**
     * @return list<Preset>
     */
    public static function all(): array
    {
        return [
            self::grade(self::ENTRY, 'Entry level', 'G1', '20000.00', '24000.00'),
            self::grade(self::SKILLED, 'Skilled staff', 'G2', '24000.00', '32000.00'),
            self::grade(self::SUPERVISOR, 'Supervisor or specialist', 'G3', '32000.00', '45000.00'),
            self::grade(self::MANAGER, 'Manager', 'G4', '45000.00', '70000.00'),
            self::grade(self::SENIOR, 'Senior manager', 'G5', '70000.00', '100000.00'),
        ];
    }

    private static function grade(string $key, string $name, string $code, string $min, string $max): Preset
    {
        return new Preset($key, [
            'name' => $name,
            'code' => $code,
            'min_monthly_pay' => $min,
            'max_monthly_pay' => $max,
            'is_active' => true,
        ]);
    }
}
