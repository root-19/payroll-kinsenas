<?php

namespace App\Enums;

enum PayrollStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Paid = 'paid';

    public function label(): string
    {
        return $this === self::Submitted ? 'Waiting for approval' : ucfirst($this->value);
    }

    /**
     * Get the statuses with locked figures. Only these count anywhere else.
     *
     * @return list<self>
     */
    public static function locked(): array
    {
        return [self::Approved, self::Paid];
    }

    public function isLocked(): bool
    {
        return in_array($this, self::locked(), true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
