<?php

namespace App\Enums;

/**
 * Which payrolls of a month SSS, PhilHealth and Pag-IBIG come from.
 */
enum ContributionTiming: string
{
    case Split = 'split';
    case First = 'first';
    case Last = 'last';

    public function label(): string
    {
        return match ($this) {
            self::Split => 'Divide over every cut-off of the month',
            self::First => 'All from the first cut-off',
            self::Last => 'All from the last cut-off',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $timing) => ['value' => $timing->value, 'label' => $timing->label()], self::cases());
    }
}
