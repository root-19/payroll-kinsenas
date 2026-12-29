<?php

namespace App\Support\Payroll;

/**
 * Decimal amounts as strings. Steps keep ten decimals, and only a finished
 * line is rounded: to the nearest centavo, with half a centavo rounded up.
 */
final class Money
{
    private const int SCALE = 10;

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    public static function round(string $amount): string
    {
        return bcadd($amount, bccomp($amount, '0', self::SCALE) < 0 ? '-0.005' : '0.005', 2);
    }

    /**
     * Multiply without rounding.
     *
     * @param  numeric-string  ...$factors
     * @return numeric-string
     */
    public static function times(string ...$factors): string
    {
        return array_reduce($factors, fn (string $product, string $factor) => bcmul($product, $factor, self::SCALE), '1');
    }

    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $by
     * @return numeric-string
     */
    public static function divide(string $amount, string $by): string
    {
        return bcdiv($amount, $by, self::SCALE);
    }

    /**
     * Add amounts in centavos.
     *
     * @param  iterable<numeric-string>  $amounts
     * @return numeric-string
     */
    public static function sum(iterable $amounts): string
    {
        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, $amount, 2);
        }

        return $total;
    }

    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $less
     * @return numeric-string
     */
    public static function minus(string $amount, string $less): string
    {
        return bcsub($amount, $less, 2);
    }

    /**
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string
     */
    public static function min(string $a, string $b): string
    {
        return bccomp($a, $b, self::SCALE) <= 0 ? $a : $b;
    }

    /**
     * @param  numeric-string  $a
     * @param  numeric-string  $b
     * @return numeric-string
     */
    public static function max(string $a, string $b): string
    {
        return bccomp($a, $b, self::SCALE) >= 0 ? $a : $b;
    }

    /**
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    public static function atLeastZero(string $amount): string
    {
        return self::max($amount, '0.00');
    }

    /**
     * @param  numeric-string  $amount
     */
    public static function isZero(string $amount): bool
    {
        return bccomp($amount, '0', self::SCALE) === 0;
    }

    /**
     * @param  numeric-string  $amount
     */
    public static function isPositive(string $amount): bool
    {
        return bccomp($amount, '0', self::SCALE) > 0;
    }

    /**
     * Write an amount for people, such as ₱12,500.00.
     *
     * @param  numeric-string  $amount
     */
    public static function format(string $amount): string
    {
        [$whole, $cents] = explode('.', bcadd(ltrim($amount, '-'), '0', 2));

        return (bccomp($amount, '0', 2) < 0 ? '-' : '')
            .'₱'.strrev(implode(',', str_split(strrev($whole), 3))).'.'.$cents;
    }
}
