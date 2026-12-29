<?php

namespace App\Enums;

/**
 * How many days a leave type gives.
 */
enum LeaveBasis: string
{
    /** A balance that starts again each year. */
    case Yearly = 'yearly';
    /** A number of days each time it happens, such as each childbirth. */
    case Event = 'event';
    /** No limit, such as leave without pay. */
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Yearly => 'Yearly balance',
            self::Event => 'Per event',
            self::None => 'No limit',
        };
    }
}
