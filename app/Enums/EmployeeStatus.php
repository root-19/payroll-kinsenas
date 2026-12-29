<?php

namespace App\Enums;

enum EmployeeStatus: string
{
    case Active = 'active';
    case OnLeave = 'on_leave';
    case Suspended = 'suspended';
    case Resigned = 'resigned';
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::OnLeave => 'On leave',
            default => ucfirst($this->value),
        };
    }

    /**
     * Determine if the person has left the company, which needs an end date.
     */
    public function hasLeft(): bool
    {
        return $this === self::Resigned || $this === self::Terminated;
    }
}
