<?php

namespace App\Enums;

enum LeaveStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    /** Requests that hold days: nobody can file over them. */
    public const array HOLDING = [self::Pending, self::Approved];

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
