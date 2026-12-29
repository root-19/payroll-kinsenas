<?php

namespace App\Support;

/**
 * Government and bank numbers: stored as digits, shown masked or grouped.
 */
final class PrivateNumber
{
    /**
     * The employee fields that hold a private number.
     */
    public const array FIELDS = ['tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'bank_account_number'];

    public static function digits(?string $value): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /**
     * Show only the last four digits.
     */
    public static function mask(?string $number): ?string
    {
        return $number === null ? null : '•••• '.substr($number, -4);
    }

    /**
     * Group the digits the way each agency prints them.
     */
    public static function format(string $field, ?string $number): ?string
    {
        if ($number === null) {
            return null;
        }

        $groups = match (true) {
            $field === 'tin' => [3, 3, 3, 5],
            $field === 'sss_number' && strlen($number) === 10 => [2, 7, 1],
            $field === 'philhealth_number' && strlen($number) === 12 => [2, 9, 1],
            $field === 'pagibig_number' && strlen($number) === 12 => [4, 4, 4],
            default => null,
        };

        if ($groups === null) {
            return $number;
        }

        $parts = [];
        $offset = 0;

        foreach ($groups as $length) {
            $parts[] = substr($number, $offset, $length);
            $offset += $length;
        }

        return implode('-', array_filter($parts, fn (string $part) => $part !== ''));
    }
}
