<?php

namespace Tests\Feature\Leave;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\LeaveYearClosing;
use App\Models\LeaveYearClosingLine;
use App\Support\CommonLeaveTypes;
use App\Support\Leave\LeavePolicy;
use App\Support\Leave\LeaveYearEnd;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

class LeavePolicyTest extends LeaveTestCase
{
    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, mixed>  $person
     */
    #[DataProvider('proposals')]
    public function test_who_gets_how_much(array $rules, array $person, float $days, string $reason, bool $isFlagged = false): void
    {
        $proposal = LeavePolicy::propose($this->employee($person), $this->type(attributes: ['days_per_year' => 10, ...$rules]), 2026);

        $this->assertSame($days, (float) $proposal['days']);
        $this->assertStringContainsString($reason, $proposal['reason']);
        $this->assertSame($isFlagged, $proposal['check'] !== null);
    }

    /**
     * Today is 1 June 2026.
     *
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: float, 3: string, 4?: bool}>
     */
    public static function proposals(): array
    {
        $prorated = ['eligibility' => 'everyone', 'first_year' => 'prorated'];

        return [
            'regular since last year' => [[], ['regularized_on' => '2025-07-15'], 10, 'Full year'],
            'regular without a date' => [[], [], 10, 'Full year', true],
            'probationary' => [[], ['employment_status' => 'probationary'], 0, 'Not regular'],
            'everyone' => [['eligibility' => 'everyone'], ['employment_status' => 'probationary'], 10, 'Full year'],
            'months reached' => [['eligibility' => 'months', 'eligibility_months' => 12], ['date_hired' => '2025-05-15'], 10, 'starting on May 15, 2026'],
            'months not reached' => [['eligibility' => 'months', 'eligibility_months' => 12], ['date_hired' => '2025-06-02'], 0, 'Jun 2, 2026'],
            'full in the first year' => [['eligibility' => 'everyone'], ['date_hired' => '2026-05-31'], 10, 'Full days'],
            'prorated from January 1' => [$prorated, ['date_hired' => '2026-01-01'], 10, 'Full year'],
            'prorated from January 2' => [$prorated, ['date_hired' => '2026-01-02'], 10, '12 of 12'],
            // 10 x 8 / 12 = 6.67
            'prorated from May 31' => [$prorated, ['date_hired' => '2026-05-31'], 6.5, '8 of 12'],
            // 10 x 10 / 12 = 8.33
            'prorated from March' => [$prorated, ['date_hired' => '2026-03-10'], 8.5, '10 of 12'],
            'prorated from regularisation' => [['first_year' => 'prorated'], ['regularized_on' => '2026-04-01'], 7.5, '9 of 12'],
        ];
    }

    public function test_prorating_december_and_quarter_days(): void
    {
        $this->assertSame(0.5, LeavePolicy::prorate(5, 1));
        $this->assertSame(1.5, LeavePolicy::prorate(15, 1));
        $this->assertSame(5.0, LeavePolicy::prorate(5, 12));
    }

    public function test_the_law_overrides_the_regular_only_rule(): void
    {
        $person = $this->employee(['employment_status' => 'probationary', 'date_hired' => '2026-05-20']);

        foreach (['Maternity Leave', 'Paternity Leave'] as $name) {
            $type = $this->type($name, ['eligibility' => 'regular', 'days_per_year' => 7]);
            $this->assertSame(7.0, (float) LeavePolicy::propose($person, $type, 2026)['days']);
        }
    }

    public function test_presets_follow_the_law(): void
    {
        $presets = array_column(CommonLeaveTypes::presets(), null, 'key');

        $this->assertSame(['months', 12, 'cash'], [
            $presets['service-incentive']->values['eligibility'],
            $presets['service-incentive']->values['eligibility_months'],
            $presets['service-incentive']->values['unused_policy'],
        ]);
        $this->assertTrue($presets['maternity']->values['counts_calendar_days']);
        $this->assertSame('event', $presets['paternity']->values['balance_basis']);
        $this->assertSame('regular', $presets['vacation']->values['eligibility']);
        $this->assertFalse($presets['without-pay']->values['is_paid']);
        $this->assertSame('none', $presets['without-pay']->values['balance_basis']);
    }

    public function test_balances_are_set_up_once(): void
    {
        $ana = $this->employee(['last_name' => 'Abad', 'regularized_on' => '2025-01-01']);
        $this->employee(['last_name' => 'Bato', 'employment_status' => 'probationary']);
        $type = $this->type();

        $this->get(route('leave.balances.set-up', ['year' => 2026]))->assertInertia(fn (Assert $page) => $page
            ->component('leave/set-up')->has('rows', 2)
            ->where('rows.0.days', 5)->where('rows.0.selected', true)
            ->where('rows.1.days', 0)->where('rows.1.selected', false));
        $this->assertSame(0, LeaveBalance::query()->count(), 'The review must not store anything.');

        $save = fn (float $days) => $this->post(route('leave.balances.set-up.store'), [
            'year' => 2026, 'rows' => [['employee_id' => $ana->id, 'leave_type_id' => $type->id, 'days' => $days]],
        ])->assertSessionHasNoErrors();
        $save(6.5);
        $save(9);

        $this->assertSame('6.50', LeaveBalance::query()->sole()->entitlement);
        $this->get(route('leave.balances.set-up', ['year' => 2026]))->assertInertia(fn (Assert $page) => $page->has('rows', 1));
    }

    public function test_someone_who_becomes_regular_is_offered_and_not_added(): void
    {
        $ben = $this->employee(['employment_status' => 'probationary']);
        $this->type();
        $ready = fn () => $this->get(route('leave.balances.index'))->inertiaProps('readyCount');

        $this->assertSame(0, $ready());
        $ben->update(['employment_status' => 'regular', 'regularized_on' => '2026-06-01']);
        $this->assertSame(1, $ready());
        $this->assertSame(0, LeaveBalance::query()->count());
    }

    public function test_set_up_refuses_other_companies(): void
    {
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);

        $this->post(route('leave.balances.set-up.store'), [
            'year' => 2026, 'rows' => [['employee_id' => $theirs->id, 'leave_type_id' => $this->type()->id, 'days' => 5]],
        ])->assertSessionHasErrors('rows');
        $this->assertSame(0, LeaveBalance::query()->count());
    }

    public function test_adjustments_need_a_reason_and_keep_a_record(): void
    {
        $ana = $this->employee();
        $type = $this->type();
        $this->balance($ana, $type, 5);
        $adjust = fn (array $changes) => $this->post(route('leave.balances.adjust', $ana), [
            'year' => 2026, 'leave_type_id' => $type->id, 'days' => 1.5, 'reason' => 'Worked on a holiday', ...$changes,
        ]);

        $adjust(['reason' => ''])->assertSessionHasErrors('reason');
        $adjust(['days' => 0])->assertSessionHasErrors('days');
        $adjust(['days' => -6])->assertSessionHasErrors('days');
        $adjust([])->assertSessionHasNoErrors();

        $this->assertSame(6.5, $this->summary($ana, $type)->available());
        $this->get(route('leave.balances.show', $ana))->assertInertia(fn (Assert $page) => $page
            ->component('leave/balance')->where('adjustments.0.by', $this->user->name)->where('adjustments.0.days', 1.5));
    }

    public function test_changing_a_leave_type_keeps_saved_balances(): void
    {
        $ana = $this->employee();
        $type = $this->type();
        $this->balance($ana, $type, 5);

        $this->put(route('company.leave-types.update', $type), $this->settings($type, ['days_per_year' => '12', 'eligibility' => 'everyone']))
            ->assertSessionHasNoErrors();

        $this->assertSame('12.00', $type->refresh()->days_per_year);
        $this->assertSame(5.0, $this->summary($ana, $type)->available());
    }

    public function test_settings_that_do_not_apply_are_cleared(): void
    {
        $type = $this->type();
        $save = fn (array $changes) => $this->put(route('company.leave-types.update', $type), $this->settings($type, $changes));

        $save(['unused_policy' => 'cash', 'carry_max_days' => '3', 'carry_expires' => '03-31'])->assertSessionHasNoErrors();
        $this->assertNull($type->refresh()->carry_max_days);
        $save(['eligibility' => 'months', 'eligibility_months' => ''])->assertSessionHasErrors('eligibility_months');
        $save(['unused_policy' => 'carry', 'carry_expires' => '02-29'])->assertSessionHasErrors('carry_expires');
        $save(['unused_policy' => 'carry', 'carry_max_days' => '3', 'carry_expires' => '03-31'])->assertSessionHasNoErrors();
        $this->assertSame('03-31', $type->refresh()->carry_expires);
    }

    public function test_a_leave_type_in_use_is_not_deleted(): void
    {
        $type = $this->type();
        $this->balance($this->employee(), $type);

        $this->delete(route('company.leave-types.destroy', $type))->assertInertiaFlash('toast.type', 'error');
        $this->assertModelExists($type);
    }

    public function test_closing_a_year_applies_each_policy(): void
    {
        $ana = $this->employee();
        $forfeit = $this->type('Sick Leave');
        $carry = $this->type('Vacation Leave', ['unused_policy' => 'carry', 'carry_max_days' => 3, 'carry_expires' => '03-31']);
        $cash = $this->type('Service Incentive Leave', ['unused_policy' => 'cash']);

        foreach ([$forfeit, $carry, $cash] as $type) {
            $this->balance($ana, $type, 5);
        }

        $this->approved($ana, $cash, '2026-06-08');
        $this->travelTo('2027-01-05');
        $this->close()->assertSessionHasNoErrors();

        $lines = LeaveYearClosing::query()->sole()->lines->keyBy('leave_type_id');
        $this->assertSame(['5.00', '0.00', '0.00', '5.00'], $this->lineDays($lines[$forfeit->id]));
        $this->assertSame(['5.00', '3.00', '0.00', '2.00'], $this->lineDays($lines[$carry->id]));
        $this->assertSame(['4.00', '0.00', '4.00', '0.00'], $this->lineDays($lines[$cash->id]));

        $next = LeaveBalance::query()->where('year', 2027)->sole();
        $this->assertSame([$carry->id, null, '3.00', '2027-03-31'], [
            $next->leave_type_id, $next->entitlement, $next->carried_days, substr((string) $next->carried_expires_on, 0, 10),
        ]);

        $this->assertSame([$cash->id], LeaveYearEnd::unpaidCash($this->company)->pluck('leave_type_id')->all());
        $this->assertCount(0, LeaveYearEnd::unpaidCash($this->otherCompany));

        // Carried days do not stand in the way of the new year's own days.
        $this->post(route('leave.balances.set-up.store'), [
            'year' => 2027, 'rows' => [['employee_id' => $ana->id, 'leave_type_id' => $carry->id, 'days' => 5]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(8.0, $this->summary($ana, $carry, 2027)->available());
    }

    public function test_a_year_closes_once_and_stays_closed(): void
    {
        $ana = $this->employee();
        $type = $this->type(attributes: ['unused_policy' => 'carry']);
        $this->balance($ana, $type, 5);
        $request = $this->approved($ana, $type, '2026-06-08');

        $this->close()->assertSessionHasErrors('year');

        $this->travelTo('2027-01-05');
        $rows = LeaveYearEnd::review($this->company, 2026);
        $this->close($rows)->assertSessionHasNoErrors();
        $this->close($rows)->assertSessionHasErrors('year');

        $this->assertSame(1, LeaveYearClosing::query()->count());
        $this->assertSame('4.00', LeaveBalance::query()->where('year', 2027)->sole()->carried_days);

        $this->post(route('leave.requests.cancel', $request))->assertSessionHasErrors('status');
        $this->post(route('leave.requests.store'), $this->filing($ana, $type, '2026-06-09'))->assertSessionHasErrors('start_date');
        $this->post(route('leave.balances.adjust', $ana), ['year' => 2026, 'leave_type_id' => $type->id, 'days' => 1, 'reason' => 'Late'])
            ->assertSessionHasErrors('days');

        // New rules apply to the next closing only.
        $type->update(['unused_policy' => 'cash']);
        $this->get(route('leave.balances.close-year', ['year' => 2026]))->assertInertia(fn (Assert $page) => $page
            ->where('closing.lines.0.carried', 4)->where('closing.closed_by', $this->user->name)->where('rows', []));
    }

    public function test_pending_requests_hold_up_the_closing(): void
    {
        $ana = $this->employee();
        $type = $this->type();
        $this->balance($ana, $type, 5);
        $this->filed($ana, $type, '2026-06-08');
        $this->travelTo('2027-01-05');

        $this->close()->assertSessionHasErrors('year');
    }

    public function test_the_owner_can_change_a_result_within_the_unused_days(): void
    {
        $ana = $this->employee();
        $this->balance($ana, $this->type(), 5);
        $this->travelTo('2027-01-05');
        $rows = LeaveYearEnd::review($this->company, 2026);

        $this->close([])->assertSessionHasErrors('rows');
        $this->close([[...$rows[0], 'carry' => 3, 'cash' => 2.5]])->assertSessionHasErrors('rows');
        $this->assertSame(0, LeaveYearClosing::query()->count());

        $this->close([[...$rows[0], 'carry' => 2, 'cash' => 2.5]])->assertSessionHasNoErrors();
        $line = LeaveYearClosing::query()->sole()->lines->sole();
        $this->assertSame(['5.00', '2.00', '2.50', '0.50'], $this->lineDays($line));
        $this->assertTrue($line->was_edited);
    }

    public function test_nothing_is_carried_over_for_someone_who_left(): void
    {
        $ana = $this->employee();
        $this->balance($ana, $this->type(attributes: ['unused_policy' => 'carry']), 5);
        $ana->update(['status' => 'resigned', 'end_date' => '2026-11-30']);
        $this->travelTo('2027-01-05');

        $row = LeaveYearEnd::review($this->company, 2026)[0];

        $this->assertSame(0.0, $row['carry']);
        $this->assertStringContainsString('Left on', (string) $row['note']);
    }

    public function test_carried_days_expire_unless_used_in_time(): void
    {
        $ana = $this->employee();
        $type = $this->type();
        $this->balance($ana, $type, 5, attributes: ['carried_days' => 3, 'carried_expires_on' => '2026-06-30']);
        $this->approved($ana, $type, '2026-06-08');

        $this->assertSame(7.0, $this->summary($ana, $type)->available());
        // Seven days after the expiry date: only five of the new year count.
        $this->getJson(route('leave.requests.preview', $this->filing($ana, $type, '2026-07-01', '2026-07-09')))
            ->assertJsonPath('days', 7)->assertJsonPath('balances.0.after', -2);

        $this->travelTo('2026-07-01');
        $this->assertSame(2.0, $this->summary($ana, $type)->expired());
        $this->assertSame(5.0, $this->summary($ana, $type)->available());
    }

    public function test_the_regular_date_follows_the_employment_status(): void
    {
        $this->post(route('employees.store'), $this->form(['regularized_on' => '2025-01-01']))->assertSessionHasErrors('regularized_on');
        $this->post(route('employees.store'), $this->form(['regularized_on' => '2025-08-03']))->assertSessionHasNoErrors();
        $employee = Employee::query()->sole();
        $this->assertSame('2025-08-03', $employee->regularized_on?->toDateString());

        // The status dialog leaves it alone.
        $this->patch(route('employees.status.update', $employee), ['status' => 'on_leave'])->assertSessionHasNoErrors();
        $this->assertNotNull($employee->refresh()->regularized_on);

        $this->post(route('employees.update', $employee), $this->form(['employment_status' => 'contractual', 'regularized_on' => '2025-08-03']))
            ->assertSessionHasNoErrors();
        $this->assertNull($employee->refresh()->regularized_on);
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    private function close(?array $rows = null): TestResponse
    {
        return $this->post(route('leave.balances.close-year.store'), [
            'year' => 2026, 'rows' => $rows ?? LeaveYearEnd::review($this->company, 2026),
        ]);
    }

    /**
     * @return list<string>
     */
    private function lineDays(LeaveYearClosingLine $line): array
    {
        return [$line->unused_days, $line->carried_days, $line->cash_days, $line->forfeited_days];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function settings(LeaveType $type, array $changes): array
    {
        return [
            'name' => $type->name, 'code' => $type->code, 'days_per_year' => '5', 'balance_basis' => 'yearly', 'counts_calendar_days' => false,
            'eligibility' => 'regular', 'eligibility_months' => '', 'first_year' => 'full', 'unused_policy' => 'forfeit',
            'carry_max_days' => '', 'carry_expires' => '', 'is_paid' => true, 'notes' => '', 'is_active' => true, ...$changes,
        ];
    }
}
