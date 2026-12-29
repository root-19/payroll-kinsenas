<?php

namespace App\Enums;

enum HolidayType: string
{
    case Regular = 'regular';
    case SpecialNonWorking = 'special_non_working';
    case SpecialWorking = 'special_working';

    /**
     * Get the name shown to users.
     */
    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular holiday',
            self::SpecialNonWorking => 'Special non-working day',
            self::SpecialWorking => 'Special working day',
        };
    }

    /**
     * Determine if offices and banks are normally closed on this day.
     */
    public function isNonWorking(): bool
    {
        return $this !== self::SpecialWorking;
    }

    /**
     * Get the choices for a select field.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
