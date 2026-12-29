<?php

namespace Tests\Unit;

use App\Enums\SalaryType;
use App\Support\PayRates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayRatesTest extends TestCase
{
    /**
     * @param  numeric-string  $pay
     * @param  numeric-string  $days
     * @param  array{string, string, string}  $expected
     */
    #[DataProvider('examples')]
    public function test_it_converts_between_monthly_daily_and_hourly(SalaryType $type, string $pay, string $days, array $expected): void
    {
        $this->assertSame($expected, array_values(PayRates::from($type, $pay, $days)->toArray()));
    }

    /**
     * The same examples are checked against the form preview in
     * resources/js/lib/pay-rates.ts.
     *
     * @return array<string, array{SalaryType, string, string, array{string, string, string}}>
     */
    public static function examples(): array
    {
        return [
            // 25,000 x 12 / 313 = 958.466...
            'monthly, six days' => [SalaryType::Monthly, '25000', '313', ['25000.00', '958.47', '119.81']],
            'monthly, five days' => [SalaryType::Monthly, '25000.00', '261.0', ['25000.00', '1149.43', '143.68']],
            'monthly, all days paid' => [SalaryType::Monthly, '36500', '365', ['36500.00', '1200.00', '150.00']],
            // 695 x 313 / 12 = 18,127.9166...
            'daily, six days' => [SalaryType::Daily, '695', '313', ['18127.92', '695.00', '86.88']],
            'hourly, five days' => [SalaryType::Hourly, '100', '261', ['17400.00', '800.00', '100.00']],
            'own days per year' => [SalaryType::Daily, '700', '305.5', ['17820.83', '700.00', '87.50']],
            // 0.04 / 8 = 0.005 exactly, which rounds up.
            'half a centavo' => [SalaryType::Daily, '0.04', '300', ['1.00', '0.04', '0.01']],
            'largest pay' => [SalaryType::Hourly, '9999999.99', '400', ['2666666664.00', '79999999.92', '9999999.99']],
        ];
    }
}
