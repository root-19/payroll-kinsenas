<?php

namespace App\Enums;

enum PunchAction: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return $this === self::In ? 'Time in' : 'Time out';
    }
}
