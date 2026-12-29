<?php

namespace App\Enums;

/**
 * How many days someone gets in the year they become eligible.
 */
enum FirstYearLeave: string
{
    case Full = 'full';
    case Prorated = 'prorated';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'All days at once',
            self::Prorated => 'By months left in the year',
        };
    }
}
