<?php

namespace Tests\Feature\Payroll;

class ThirteenthMonthTest extends PayrollTestCase
{
    public function test_it_is_a_twelfth_of_the_basic_pay_earned_in_the_year(): void
    {
        $employee = $this->worker(until: '2026-12-14');
        $this->record('2026-12-15', [$employee->id => ['status' => 'absent']]);
        $this->approve($this->draft());
        $run = $this->draftOf13th();
        $row = $this->itemOf($run, $employee);

        // Earned 13,041.67 - 1,000 for the absence. The cut-off to 31 December
        // is estimated: 26,083.33 - 13,041.67 = 13,041.66. A twelfth of
        // 25,083.33 is 2,090.28.
        $this->assertSame(['2090.28', '2090.28', '2090.28'], [$row->gross, $row->net, $row->benefits]);
        $this->assertStringContainsString('no payrolls here before', implode(' ', $row->warnings ?? []));

        // Basic pay from January to November, before payrolls were kept here:
        // 25,083.33 + 286,916.63 = 311,999.96, a twelfth is 26,000.00.
        $this->adjust($run, $employee, ['kind' => 'other_basic', 'amount' => '286,916.63'])->assertSessionHasNoErrors();
        $row = $this->itemOf($run, $employee);
        $this->assertSame('26000.00', $row->gross);
        $this->assertSame([], $row->warnings);

        $this->approve($run->refresh());
        $this->post(route('payroll.runs.store'), ['type' => 'thirteenth_month', 'payday' => '2026-12-24'])->assertSessionHasErrors('period');
    }

    public function test_only_the_part_over_90000_is_taxed(): void
    {
        $employee = $this->worker(['basic_pay' => '100000'], '2026-11-30');
        $run = $this->draftOf13th();
        $this->adjust($run, $employee, ['kind' => 'other_basic', 'amount' => '1100000'])->assertSessionHasNoErrors();
        $row = $this->itemOf($run, $employee);

        // (1,100,000 + 50,000 for the last cut-off) / 12 = 95,833.33. Over the
        // limit: 5,833.33. A normal month of 100,000 is taxed at 25%.
        $this->assertSame(['95833.33', '5833.33', '1458.33'], [$row->gross, $row->taxable, $row->withholding_tax]);
        $this->assertSame('94375.00', $row->net);
    }
}
