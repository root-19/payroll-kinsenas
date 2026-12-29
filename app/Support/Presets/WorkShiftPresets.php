<?php

namespace App\Support\Presets;

use App\Enums\BusinessType;
use Illuminate\Support\Str;

/**
 * Common shifts for each business type: 8 paid hours with a 1-hour unpaid meal
 * break and at least one rest day (Labor Code, Articles 83, 85 and 91).
 */
final class WorkShiftPresets
{
    private const array WEEKDAYS = [1, 2, 3, 4, 5];

    private const array SIX_DAYS = [1, 2, 3, 4, 5, 6];

    /**
     * @return list<Preset>
     */
    public static function for(BusinessType $type): array
    {
        $office = ['Office hours', '08:00', '17:00', self::WEEKDAYS];

        $shifts = match ($type) {
            BusinessType::Retail => [
                ['Opening shift', '09:00', '18:00', self::SIX_DAYS],
                ['Closing shift', '12:00', '21:00', self::SIX_DAYS],
                $office,
            ],
            BusinessType::FoodService => [
                ['Opening shift', '06:00', '15:00', self::SIX_DAYS],
                ['Closing shift', '14:00', '23:00', self::SIX_DAYS],
                $office,
            ],
            BusinessType::Manufacturing, BusinessType::Healthcare => [
                ['Morning shift', '06:00', '15:00', self::SIX_DAYS],
                ['Afternoon shift', '14:00', '23:00', self::SIX_DAYS],
                ['Night shift', '22:00', '07:00', self::SIX_DAYS],
                $office,
            ],
            BusinessType::Construction => [
                ['Site hours', '07:00', '16:00', self::SIX_DAYS],
                $office,
            ],
            BusinessType::Logistics => [
                ['Day shift', '08:00', '17:00', self::SIX_DAYS],
                ['Night shift', '20:00', '05:00', self::SIX_DAYS],
                $office,
            ],
            BusinessType::Services, BusinessType::Other => [
                $office,
                ['Mid shift', '10:00', '19:00', self::WEEKDAYS],
            ],
        };

        return array_map(fn (array $shift) => new Preset(Str::slug($shift[0]), [
            'name' => $shift[0],
            'starts_at' => $shift[1],
            'ends_at' => $shift[2],
            'break_minutes' => 60,
            'grace_minutes' => 0,
            'work_days' => $shift[3],
            'is_active' => true,
        ]), $shifts);
    }
}
