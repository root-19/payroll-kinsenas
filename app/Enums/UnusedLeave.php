<?php

namespace App\Enums;

/**
 * What happens to unused days when a leave year is closed.
 */
enum UnusedLeave: string
{
    case Forfeit = 'forfeit';
    case Carry = 'carry';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Forfeit => 'Forfeited',
            self::Carry => 'Carried over to next year',
            self::Cash => 'Converted to cash',
        };
    }
}
