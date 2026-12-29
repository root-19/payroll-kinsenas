<?php

namespace App\Enums;

/**
 * Who gets a yearly leave balance.
 */
enum LeaveEligibility: string
{
    case Regular = 'regular';
    case Everyone = 'everyone';
    case Months = 'months';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular employees only',
            self::Everyone => 'Everyone, from the date hired',
            self::Months => 'After months of service',
        };
    }
}
