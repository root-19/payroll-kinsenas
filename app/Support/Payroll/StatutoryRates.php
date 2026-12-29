<?php

namespace App\Support\Payroll;

use App\Enums\PayFrequency;
use RuntimeException;

/**
 * The pay rules in force on a date. The tables and their sources are in
 * config/statutory.php.
 *
 * @phpstan-type Sss array{from: string, employee: numeric-string, employer: numeric-string, min_credit: numeric-string, max_credit: numeric-string, step: numeric-string, regular_limit: numeric-string, ec_low: numeric-string, ec_high: numeric-string, ec_high_from: numeric-string}
 * @phpstan-type PhilHealth array{from: string, share: numeric-string, floor: numeric-string, ceiling: numeric-string}
 * @phpstan-type PagIbig array{from: string, ceiling: numeric-string, low_pay: numeric-string, employee_low: numeric-string, employee: numeric-string, employer: numeric-string}
 * @phpstan-type Bracket array{numeric-string, numeric-string, numeric-string}
 * @phpstan-type Premiums array{from: string, worked: array<string, array{numeric-string, numeric-string}>, unworked: array<string, numeric-string>, overtime: numeric-string, overtime_day_off: numeric-string, night: numeric-string, night_starts: int, night_ends: int}
 */
final class StatutoryRates
{
    /**
     * @var array<string, list<array<string, mixed>>>|null
     */
    private static ?array $tables = null;

    /**
     * @param  string|null  $date  Y-m-d, or null for the latest rates
     */
    private function __construct(private readonly ?string $date) {}

    public static function on(?string $date): self
    {
        return new self($date);
    }

    /**
     * Get the first day that every table covers.
     */
    public static function firstDate(): string
    {
        $latest = '';

        foreach (self::tables() as $versions) {
            $dates = array_map(fn (array $version) => (string) $version['from'], $versions);
            sort($dates);
            $latest = max($latest, $dates[0] ?? '');
        }

        return $latest;
    }

    /**
     * @return Sss
     */
    public function sss(): array
    {
        /** @var Sss */
        return $this->table('sss');
    }

    /**
     * @return PhilHealth
     */
    public function philHealth(): array
    {
        /** @var PhilHealth */
        return $this->table('philhealth');
    }

    /**
     * @return PagIbig
     */
    public function pagIbig(): array
    {
        /** @var PagIbig */
        return $this->table('pagibig');
    }

    /**
     * @return Premiums
     */
    public function premiums(): array
    {
        /** @var Premiums */
        return $this->table('premiums');
    }

    /**
     * Get the yearly limit of tax-free 13th month pay and other benefits.
     *
     * @return numeric-string
     */
    public function benefitsLimit(): string
    {
        /** @var array{amount: numeric-string} $table */
        $table = $this->table('benefits_limit');

        return $table['amount'];
    }

    /**
     * Get the tax to withhold from the taxable pay of one period.
     *
     * @param  numeric-string  $taxable
     * @return numeric-string
     */
    public function withholdingTax(string $taxable, PayFrequency $frequency = PayFrequency::Monthly): string
    {
        /** @var array<string, list<Bracket>> $table */
        $table = $this->table('withholding_tax');

        foreach ($table[$frequency->value] as [$over, $base, $rate]) {
            if (bccomp($taxable, $over, 2) > 0) {
                return Money::round(bcadd($base, Money::times(bcsub($taxable, $over, 2), $rate), 10));
            }
        }

        return '0.00';
    }

    /**
     * @return array<string, mixed>
     */
    private function table(string $name): array
    {
        $latest = null;

        foreach (self::tables()[$name] as $version) {
            if (($this->date === null || $version['from'] <= $this->date) && ($latest === null || $version['from'] > $latest['from'])) {
                $latest = $version;
            }
        }

        return $latest ?? throw new RuntimeException("There is no {$name} table for {$this->date}.");
    }

    /**
     * Read the file itself, so that plain unit tests work too.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private static function tables(): array
    {
        return self::$tables ??= require dirname(__DIR__, 3).'/config/statutory.php';
    }
}
