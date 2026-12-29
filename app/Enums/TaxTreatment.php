<?php

namespace App\Enums;

enum TaxTreatment: string
{
    case Taxable = 'taxable';
    case NonTaxable = 'non_taxable';
    case Benefit = 'benefit';

    public function label(): string
    {
        return match ($this) {
            self::Taxable => 'Taxable',
            self::NonTaxable => 'Not taxable',
            self::Benefit => 'Other benefit, tax-free up to the ₱90,000 yearly limit',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $tax) => ['value' => $tax->value, 'label' => $tax->label()], self::cases());
    }
}
