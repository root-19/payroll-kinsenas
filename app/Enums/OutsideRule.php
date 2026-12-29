<?php

namespace App\Enums;

/**
 * What happens to a punch that is not at a work site or on the office network.
 */
enum OutsideRule: string
{
    case Flag = 'flag';
    case Block = 'block';
}
