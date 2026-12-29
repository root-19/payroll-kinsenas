<?php

namespace App\Enums;

enum PayrollRunType: string
{
    case Regular = 'regular';
    case ThirteenthMonth = 'thirteenth_month';

    public function label(): string
    {
        return $this === self::Regular ? 'Regular payroll' : '13th month pay';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
