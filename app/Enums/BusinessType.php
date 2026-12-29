<?php

namespace App\Enums;

enum BusinessType: string
{
    case Retail = 'retail';
    case FoodService = 'food_service';
    case Services = 'services';
    case Manufacturing = 'manufacturing';
    case Construction = 'construction';
    case Logistics = 'logistics';
    case Healthcare = 'healthcare';
    case Other = 'other';

    /**
     * Get the name shown to users.
     */
    public function label(): string
    {
        return match ($this) {
            self::Retail => 'Retail',
            self::FoodService => 'Food service',
            self::Services => 'Office or services',
            self::Manufacturing => 'Manufacturing',
            self::Construction => 'Construction',
            self::Logistics => 'Logistics',
            self::Healthcare => 'Healthcare',
            self::Other => 'Other',
        };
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
