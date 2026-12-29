<?php

namespace Tests\Feature\Company;

use App\Enums\HolidayType;
use App\Models\Holiday;
use App\Models\PayrollSchedule;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

class PayrollScheduleTest extends CompanyTestCase
{
    private const array SEMI_MONTHLY = [
        'frequency' => 'semi_monthly', 'first_cutoff_day' => 15, 'first_pay_day' => 15,
        'second_cutoff_day' => 31, 'second_pay_day' => 31, 'move_payday_earlier' => true,
    ];

    /**
     * @param  array<string, mixed>  $schedule
     * @param  array<string, string>  $closed
     * @return list<string>
     */
    private function periods(array $schedule, string $from, int $count, array $closed = []): array
    {
        return array_map(
            fn (array $period) => "{$period['start']}..{$period['end']} {$period['payday']}",
            (new PayPeriods(new PayrollSchedule($schedule), $closed))->upcoming(CarbonImmutable::parse($from), $count),
        );
    }

    public function test_semi_monthly_periods_through_february(): void
    {
        $schedule = [...self::SEMI_MONTHLY, 'move_payday_earlier' => false];

        $this->assertSame([
            '2027-01-16..2027-01-31 2027-01-31',
            '2027-02-01..2027-02-15 2027-02-15',
            '2027-02-16..2027-02-28 2027-02-28',
            '2027-03-01..2027-03-15 2027-03-15',
        ], $this->periods($schedule, '2027-01-16', 4));
        $this->assertSame(['2028-02-16..2028-02-29 2028-02-29'], $this->periods($schedule, '2028-02-16', 1));
    }

    public function test_paydays_on_weekends_and_holidays_move_to_the_previous_working_day(): void
    {
        // 31 January 2027 is a Sunday.
        $this->assertSame(['2027-01-16..2027-01-31 2027-01-29'], $this->periods(self::SEMI_MONTHLY, '2027-01-16', 1));

        $closed = ['2026-12-31' => 'Last Day of the Year', '2026-12-30' => 'Rizal Day'];
        $this->assertSame(['2026-12-16..2026-12-31 2026-12-29'], $this->periods(self::SEMI_MONTHLY, '2026-12-27', 1, $closed));

        // The period is still listed on the moved payday, and gone the day after.
        $this->assertSame(['2027-01-16..2027-01-31 2027-01-29'], $this->periods(self::SEMI_MONTHLY, '2027-01-29', 1));
        $this->assertSame(['2027-02-01..2027-02-15 2027-02-15'], $this->periods(self::SEMI_MONTHLY, '2027-01-30', 1));
    }

    public function test_cutoffs_that_cross_months_and_paydays_after_the_cutoff(): void
    {
        $schedule = [...self::SEMI_MONTHLY, 'first_cutoff_day' => 10, 'second_cutoff_day' => 25, 'second_pay_day' => 30, 'move_payday_earlier' => false];

        $this->assertSame([
            '2027-01-26..2027-02-10 2027-02-15',
            '2027-02-11..2027-02-25 2027-02-28',
            '2027-02-26..2027-03-10 2027-03-15',
        ], $this->periods($schedule, '2027-02-01', 3));
    }

    public function test_monthly_paydays_in_the_next_month_do_not_collide_in_february(): void
    {
        $schedule = ['frequency' => 'monthly', 'first_cutoff_day' => 31, 'first_pay_day' => 30, 'move_payday_earlier' => false];

        $this->assertSame([
            '2027-01-01..2027-01-31 2027-02-28',
            '2027-02-01..2027-02-28 2027-03-30',
        ], $this->periods($schedule, '2027-02-01', 2));
    }

    public function test_weekly_periods(): void
    {
        $schedule = ['frequency' => 'weekly', 'cutoff_weekday' => 6, 'pay_weekday' => 3, 'move_payday_earlier' => true];

        $this->assertSame([
            '2026-12-20..2026-12-26 2026-12-29',
            '2026-12-27..2027-01-02 2027-01-06',
        ], $this->periods($schedule, '2026-12-27', 2, ['2026-12-30' => 'Rizal Day']));
    }

    public function test_a_company_has_one_schedule(): void
    {
        $this->get(route('company.payroll-schedule.edit'))->assertInertia(
            fn (Assert $page) => $page->where('isSaved', false)->where('schedule.first_cutoff_day', 15)
                ->where('schedule.second_pay_day', 31)->has('periods', 6),
        );

        $this->put(route('company.payroll-schedule.update'), self::SEMI_MONTHLY)->assertSessionHasNoErrors();
        $this->put(route('company.payroll-schedule.update'), [
            'frequency' => 'weekly', 'cutoff_weekday' => 5, 'pay_weekday' => 5, 'move_payday_earlier' => false,
            'first_cutoff_day' => 3, 'company_id' => $this->otherCompany->id,
        ])->assertSessionHasNoErrors();

        $schedule = PayrollSchedule::query()->sole();
        $this->assertSame($this->company->id, $schedule->company_id);
        $this->assertNull($schedule->first_cutoff_day);
        $this->assertSame(5, $schedule->pay_weekday);
    }

    public function test_schedule_validation(): void
    {
        $url = route('company.payroll-schedule.update');

        $this->put($url, [])->assertSessionHasErrors('frequency');
        $this->put($url, ['frequency' => 'daily'])->assertSessionHasErrors('frequency');
        $this->put($url, ['frequency' => 'weekly', 'move_payday_earlier' => true])->assertSessionHasErrors(['cutoff_weekday', 'pay_weekday']);
        $this->put($url, [...self::SEMI_MONTHLY, 'first_cutoff_day' => 28])->assertSessionHasErrors('first_cutoff_day');
        $this->put($url, [...self::SEMI_MONTHLY, 'second_cutoff_day' => 15])->assertSessionHasErrors('second_cutoff_day');
        $this->put($url, [...self::SEMI_MONTHLY, 'second_pay_day' => 15, 'first_cutoff_day' => 10, 'second_cutoff_day' => 25])->assertSessionHasErrors('second_pay_day');
        $this->put($url, [...self::SEMI_MONTHLY, 'first_pay_day' => 30, 'second_pay_day' => 15])->assertSessionHasNoErrors();
        $this->put($url, ['frequency' => 'monthly', 'first_cutoff_day' => 31, 'first_pay_day' => 5, 'move_payday_earlier' => true])->assertSessionHasNoErrors();
    }

    public function test_the_preview_uses_the_holidays_of_the_company_and_saves_nothing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-27 02:00:00', 'UTC'));
        Holiday::factory()->for($this->company)->create(['date' => '2026-12-31', 'name' => 'Last Day of the Year', 'type' => HolidayType::SpecialNonWorking]);
        Holiday::factory()->for($this->company)->create(['date' => '2026-12-30', 'type' => HolidayType::SpecialWorking]);
        Holiday::factory()->for($this->otherCompany)->create(['date' => '2026-12-30']);

        $this->postJson(route('company.payroll-schedule.preview'), self::SEMI_MONTHLY)
            ->assertOk()->assertJsonCount(6, 'periods')
            ->assertJsonPath('periods.0', [
                'start' => '2026-12-16', 'end' => '2026-12-31', 'payday' => '2026-12-30',
                'usualPayday' => '2026-12-31', 'movedFor' => 'Last Day of the Year',
            ]);
        $this->postJson(route('company.payroll-schedule.preview'), [])->assertUnprocessable();
        $this->assertDatabaseCount('payroll_schedules', 0);
    }
}
