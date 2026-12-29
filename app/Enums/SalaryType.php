<?php

namespace App\Enums;

enum SalaryType: string
{
    case Monthly = 'monthly';
    case Daily = 'daily';
    case Hourly = 'hourly';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
