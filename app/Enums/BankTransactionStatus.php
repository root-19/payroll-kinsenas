<?php

namespace App\Enums;

enum BankTransactionStatus: string
{
    case Open = 'open';
    case Used = 'used';
    case Done = 'done';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
