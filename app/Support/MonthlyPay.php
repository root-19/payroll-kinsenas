<?php

namespace App\Support;

use App\Support\Payroll\StatutoryRates;

/**
 * A month's pay with SSS, PhilHealth, Pag-IBIG and the withholding tax.
 * Amounts are decimal strings, never floats.
 *
 * Payroll takes the contributions from here. The tax and net pay are for
 * estimates: they leave out overtime, allowances, 13th month pay, loans, the
 * tax exemption of minimum wage earners and year-end tax adjustments.
 *
 * The rates and their sources are in config/statutory.php. The landing page
 * calculator repeats them in resources/js/lib/ph-payroll.ts, so change both
 * together.
 */
final readonly class MonthlyPay
{
    private const int SCALE = 6;

    /**
     * SSS is the whole employee share. The part that goes to the Mandatory
     * Provident Fund (MPF) is given again on its own.
     *
     * @param  numeric-string  $gross
     * @param  numeric-string  $sss
     * @param  numeric-string  $philHealth
     * @param  numeric-string  $pagIbig
     * @param  numeric-string  $withholdingTax
     * @param  numeric-string  $deductions
     * @param  numeric-string  $net
     * @param  numeric-string  $mpf
     * @param  numeric-string  $sssEmployer  Without MPF and EC
     * @param  numeric-string  $mpfEmployer
     * @param  numeric-string  $sssEc
     * @param  numeric-string  $philHealthEmployer
     * @param  numeric-string  $pagIbigEmployer
     */
    private function __construct(
        public string $gross,
        public string $sss,
        public string $philHealth,
        public string $pagIbig,
        public string $withholdingTax,
        public string $deductions,
        public string $net,
        public string $mpf,
        public string $sssEmployer,
        public string $mpfEmployer,
        public string $sssEc,
        public string $philHealthEmployer,
        public string $pagIbigEmployer,
    ) {}

    /**
     * @param  numeric-string  $monthly
     * @param  string|null  $date  Y-m-d; the latest rates without one
     */
    public static function from(string $monthly, ?string $date = null): self
    {
        $rates = StatutoryRates::on($date);
        $gross = self::round(self::max($monthly, '0'));
        [$sss, $mpf, $sssEmployer, $mpfEmployer, $ec] = self::sss($gross, $rates);
        $philHealth = self::philHealth($gross, $rates);
        [$pagIbig, $pagIbigEmployer] = self::pagIbig($gross, $rates);
        $contributions = bcadd(bcadd($sss, $philHealth, 2), $pagIbig, 2);
        $tax = $rates->withholdingTax(self::max(bcsub($gross, $contributions, 2), '0'));
        $deductions = bcadd($contributions, $tax, 2);

        return new self(
            $gross, $sss, $philHealth, $pagIbig, $tax, $deductions, bcsub($gross, $deductions, 2),
            // Both halves of the PhilHealth premium are the same.
            $mpf, $sssEmployer, $mpfEmployer, $ec, $philHealth, $pagIbigEmployer,
        );
    }

    /**
     * Split an amount over two cut-offs without losing a centavo.
     *
     * @param  numeric-string  $amount
     * @return array{numeric-string, numeric-string}
     */
    public static function halves(string $amount): array
    {
        $first = self::round(bcdiv($amount, '2', self::SCALE));

        return [$first, bcsub($amount, $first, 2)];
    }

    /**
     * @return array{gross: string, sss: string, philHealth: string, pagIbig: string, withholdingTax: string, deductions: string, net: string}
     */
    public function toArray(): array
    {
        return [
            'gross' => $this->gross,
            'sss' => $this->sss,
            'philHealth' => $this->philHealth,
            'pagIbig' => $this->pagIbig,
            'withholdingTax' => $this->withholdingTax,
            'deductions' => $this->deductions,
            'net' => $this->net,
        ];
    }

    /**
     * @param  numeric-string  $pay
     * @return array{numeric-string, numeric-string, numeric-string, numeric-string, numeric-string} Employee, employee MPF, employer, employer MPF, EC
     */
    private static function sss(string $pay, StatutoryRates $rates): array
    {
        if (self::isZero($pay)) {
            return ['0.00', '0.00', '0.00', '0.00', '0.00'];
        }

        $table = $rates->sss();
        // Each salary credit covers pay from half a step below it.
        $nearest = bcdiv(bcadd($pay, bcdiv($table['step'], '2', 2), 2), $table['step'], 0);
        $credit = self::between(bcmul($nearest, $table['step'], 0), $table['min_credit'], $table['max_credit']);
        $mpfCredit = self::max(bcsub($credit, $table['regular_limit'], 0), '0');
        $mpfEmployer = self::share($mpfCredit, $table['employer']);

        return [
            self::share($credit, $table['employee']),
            self::share($mpfCredit, $table['employee']),
            bcsub(self::share($credit, $table['employer']), $mpfEmployer, 2),
            $mpfEmployer,
            bccomp($credit, $table['ec_high_from'], 0) >= 0 ? $table['ec_high'] : $table['ec_low'],
        ];
    }

    /**
     * @param  numeric-string  $pay
     * @return numeric-string
     */
    private static function philHealth(string $pay, StatutoryRates $rates): string
    {
        $table = $rates->philHealth();

        return self::isZero($pay)
            ? '0.00'
            : self::round(bcmul(self::between($pay, $table['floor'], $table['ceiling']), $table['share'], self::SCALE));
    }

    /**
     * @param  numeric-string  $pay
     * @return array{numeric-string, numeric-string} Employee and employer
     */
    private static function pagIbig(string $pay, StatutoryRates $rates): array
    {
        $table = $rates->pagIbig();
        $base = self::between($pay, '0', $table['ceiling']);
        $rate = bccomp($pay, $table['low_pay'], 2) <= 0 ? $table['employee_low'] : $table['employee'];

        return [
            self::round(bcmul($base, $rate, self::SCALE)),
            self::round(bcmul($base, $table['employer'], self::SCALE)),
        ];
    }

    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $rate
     * @return numeric-string
     */
    private static function share(string $amount, string $rate): string
    {
        return self::round(bcmul($amount, $rate, self::SCALE));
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
     * @param  numeric-string  $amount
     */
    private static function isZero(string $amount): bool
    {
        return bccomp($amount, '0', 2) === 0;
    }

    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $other
     * @return numeric-string
     */
    private static function max(string $amount, string $other): string
    {
        return bccomp($amount, $other, self::SCALE) >= 0 ? $amount : $other;
    }

    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $min
     * @param  numeric-string  $max
     * @return numeric-string
     */
    private static function between(string $amount, string $min, string $max): string
    {
        return bccomp($amount, $max, 2) > 0 ? $max : self::max($amount, $min);
    }
}
