<?php

namespace Tests\Feature\Payroll;

use Inertia\Testing\AssertableInertia as Assert;

/**
 * Payrolls computed and approved by the app, read back through Reports.
 */
class PayrollToReportsTest extends PayrollTestCase
{
    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function report(string $report, array $query): array
    {
        $props = [];
        $this->get(route('reports.show', [$report, ...$query]))->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    public function test_reports_agree_with_a_payroll_computed_and_approved_by_the_app(): void
    {
        $monthly = $this->worker();
        $daily = $this->worker(['salary_type' => 'daily', 'basic_pay' => '700']);
        $this->loan($monthly, ['type' => 'cash_advance', 'amount' => '1500', 'amortization' => '1000']);
        $period = ['from' => '2026-12-01', 'to' => '2026-12-31'];

        $run = $this->draft();
        $this->assertEquals(0, array_sum($this->report('payroll', $period)['totals']), 'A draft must not be reported.');

        $this->approve($run);
        $items = $run->items()->get();
        $this->assertEqualsCanonicalizing([$monthly->id, $daily->id], $items->pluck('employee_id')->all());
        $sum = fn (string ...$fields): float => round($items->sum(fn ($item) => array_sum(array_map(fn ($field) => (float) $item->getAttribute($field), $fields))), 2);

        $totals = $this->report('payroll', $period)['totals'];
        $this->assertGreaterThan(0, $totals['net']);
        $this->assertEqualsWithDelta((float) $run->net, $totals['net'], 0.001);
        $this->assertEqualsWithDelta((float) $run->gross, $totals['gross'], 0.001);
        $this->assertEqualsWithDelta((float) $run->employer_contributions, $totals['employer'], 0.001);
        $this->assertEqualsWithDelta(1000, $totals['other_deductions'], 0.001);
        $this->assertEqualsWithDelta(
            $totals['gross'] - $totals['unworked'] - $totals['contributions'] - $totals['tax'] - $totals['other_deductions'],
            $totals['net'], 0.001,
        );

        $month = ['month' => '2026-12'];
        $sss = $this->report('contributions', ['view' => 'sss', ...$month])['totals'];
        foreach (['sss_employee', 'sss_employer', 'sss_ec', 'mpf_employee', 'mpf_employer'] as $field) {
            $this->assertEqualsWithDelta($sum($field), $sss[$field], 0.001, $field);
        }

        $summary = $this->report('contributions', $month)['totals'];
        $this->assertEqualsWithDelta(
            $sum('sss_employee', 'mpf_employee', 'philhealth_employee', 'pagibig_employee', 'withholding_tax'), $summary['employee'], 0.001,
        );
        $this->assertEqualsWithDelta((float) $run->employer_contributions, $summary['employer'], 0.001);
    }
}
