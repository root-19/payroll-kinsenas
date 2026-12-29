<?php

namespace App\Support;

use App\Enums\SalaryType;

/**
 * Monthly, daily and hourly rates worked out from one basic pay.
 *
 * DOLE's formula is: monthly rate = daily rate x days per year / 12. The days
 * per year depend on which days are paid. Source: DOLE-BWC, Handbook on
 * Workers' Statutory Monetary Benefits, 2024 edition, chapter 1 section E:
 *
 * - 365: rest days, special days and regular holidays are all paid
 * - 313: rest days are unpaid, one rest day a week
 * - 261: rest days are unpaid, two rest days a week
 * - 395: works every day, with rest day and holiday premiums included
 *
 * The handbook calls these guides, so a company may use its own number.
 * An hour is 1/8 of a day (Labor Code, article 83).
 *
 * resources/js/lib/pay-rates.ts repeats this for the form preview.
 */
final readonly class PayRates
{
    public const string DEFAULT_DAYS = '313.0';

    public const int HOURS_PER_DAY = 8;

    private const int SCALE = 10;

    /**
     * @param  numeric-string  $monthly
     * @param  numeric-string  $daily
     * @param  numeric-string  $hourly
     */
    private function __construct(
        public string $monthly,
        public string $daily,
        public string $hourly,
    ) {}

    /**
     * @param  numeric-string  $basicPay
     * @param  numeric-string  $daysPerYear
     */
    public static function from(SalaryType $type, string $basicPay, string $daysPerYear): self
    {
        $hours = (string) self::HOURS_PER_DAY;

        if ($type === SalaryType::Monthly) {
            $yearly = bcmul($basicPay, '12', self::SCALE);

            return new self(
                self::round($basicPay),
                self::round(bcdiv($yearly, $daysPerYear, self::SCALE)),
                self::round(bcdiv($yearly, bcmul($daysPerYear, $hours, self::SCALE), self::SCALE)),
            );
        }

        $daily = $type === SalaryType::Daily ? $basicPay : bcmul($basicPay, $hours, self::SCALE);

        return new self(
            self::round(bcdiv(bcmul($daily, $daysPerYear, self::SCALE), '12', self::SCALE)),
            self::round($daily),
            $type === SalaryType::Hourly
                ? self::round($basicPay)
                : self::round(bcdiv($daily, $hours, self::SCALE)),
        );
    }

    /**
     * Round a positive amount to centavos, half up.
     *
     * @param  numeric-string  $amount
     * @return numeric-string
     */
    private static function round(string $amount): string
    {
        return bcadd($amount, '0.005', 2);
    }

    /**
     * @return array{monthly: string, daily: string, hourly: string}
     */
    public function toArray(): array
    {
        return ['monthly' => $this->monthly, 'daily' => $this->daily, 'hourly' => $this->hourly];
    }
}
