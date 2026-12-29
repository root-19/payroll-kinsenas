<?php

namespace App\Enums;

enum PayFrequency: string
{
    case SemiMonthly = 'semi_monthly';
    case Monthly = 'monthly';
    case Weekly = 'weekly';

    /**
     * Get the name shown to users.
     */
    public function label(): string
    {
        return match ($this) {
            self::SemiMonthly => 'Twice a month',
            self::Monthly => 'Once a month',
            self::Weekly => 'Every week',
        };
    }
}
