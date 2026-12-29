<?php

namespace Tests\Unit;

use App\Support\MonthlyPay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MonthlyPayTest extends TestCase
{
    /**
     * @param  numeric-string  $monthly
     */
    #[DataProvider('examples')]
    public function test_it_takes_contributions_and_tax_from_a_monthly_pay(string $monthly, string ...$expected): void
    {
        $this->assertSame($expected, array_values(MonthlyPay::from($monthly)->toArray()));
    }

    /**
     * Pay, then gross, SSS, PhilHealth, Pag-IBIG, tax, deductions and net. The
     * figures come from computePayroll() in resources/js/lib/ph-payroll.ts, so
     * both have to give the same result.
     *
     * @return array<string, list<string>>
     */
    public static function examples(): array
    {
        return [
            'no pay' => ['0', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00'],
            'Pag-IBIG at 1%' => ['1500', '1500.00', '250.00', '250.00', '15.00', '0.00', '515.00', '985.00'],
            'Pag-IBIG at 2%' => ['1500.01', '1500.01', '250.00', '250.00', '30.00', '0.00', '530.00', '970.01'],
            'lowest SSS credit' => ['5249.99', '5249.99', '250.00', '250.00', '105.00', '0.00', '605.00', '4644.99'],
            'next SSS credit' => ['5250', '5250.00', '275.00', '250.00', '105.00', '0.00', '630.00', '4620.00'],
            'PhilHealth floor' => ['10000', '10000.00', '500.00', '250.00', '200.00', '0.00', '950.00', '9050.00'],
            'daily rate of 700, 305.5 days' => ['17820.83', '17820.83', '900.00', '445.52', '200.00', '0.00', '1545.52', '16275.31'],
            'below the first tax bracket' => ['22483.34', '22483.34', '1125.00', '562.08', '200.00', '0.00', '1887.08', '20596.26'],
            '15% bracket' => ['24000', '24000.00', '1200.00', '600.00', '200.00', '175.05', '2175.05', '21824.95'],
            'below the highest SSS credit' => ['34749.99', '34749.99', '1725.00', '868.75', '200.00', '1668.49', '4462.24', '30287.75'],
            'highest SSS credit' => ['34750', '34750.00', '1750.00', '868.75', '200.00', '1664.74', '4483.49', '30266.51'],
            '20% bracket' => ['45000', '45000.00', '1750.00', '1125.00', '200.00', '3593.40', '6668.40', '38331.60'],
            '25% bracket' => ['72000', '72000.00', '1750.00', '1800.00', '200.00', '8937.55', '12687.55', '59312.45'],
            'PhilHealth ceiling' => ['100000.01', '100000.01', '1750.00', '2500.00', '200.00', '15762.55', '20212.55', '79787.46'],
            'edge of the 30% bracket' => ['171117.01', '171117.01', '1750.00', '2500.00', '200.00', '33541.80', '37991.80', '133125.21'],
            'edge of the 35% bracket' => ['671117', '671117.00', '1750.00', '2500.00', '200.00', '183541.80', '187991.80', '483125.20'],
            '35% bracket' => ['900000.55', '900000.55', '1750.00', '2500.00', '200.00', '263651.04', '268101.04', '631899.51'],
        ];
    }

    public function test_halves_keep_every_centavo(): void
    {
        $this->assertSame(['50.01', '50.00'], MonthlyPay::halves('100.01'));
        $this->assertSame(['0.00', '0.00'], MonthlyPay::halves('0.00'));
    }
}
