<?php

namespace App\Enums;

/**
 * Where a punch was made, as judged by the server.
 */
enum PunchPlace: string
{
    case Site = 'site';
    case Network = 'network';
    case Outside = 'outside';
    case Unclear = 'unclear';
    case NoLocation = 'no_location';

    public function isInside(): bool
    {
        return $this === self::Site || $this === self::Network;
    }

    public function label(): string
    {
        return match ($this) {
            self::Site => 'At a work site',
            self::Network => 'On the office network',
            self::Outside => 'Outside the work sites',
            self::Unclear => 'Location not precise enough',
            self::NoLocation => 'No location',
        };
    }
}
