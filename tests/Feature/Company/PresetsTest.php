<?php

namespace Tests\Feature\Company;

use App\Enums\BusinessType;
use App\Enums\HolidayType;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\PhilippineHolidays;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

class PresetsTest extends CompanyTestCase
{
    /**
     * Get the suggested rows of a page the way the review form sends them.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function suggested(string $page, array $query = []): array
    {
        $presets = $this->get(route("company.{$page}.index", $query))->assertOk()->inertiaProps('presets');

        return array_map(fn (array $preset) => ['key' => $preset['key'], ...$preset['values']], $presets);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function pages(): array
    {
        return [
            'departments' => ['departments', 'departments', 6],
            'positions' => ['positions', 'positions', 10],
            'salary grades' => ['salary-grades', 'salaryGrades', 5],
            'work shifts' => ['work-shifts', 'workShifts', 3],
            'holidays' => ['holidays', 'holidays', 21],
            'leave types' => ['leave-types', 'leaveTypes', 10],
        ];
    }

    #[DataProvider('pages')]
    public function test_saving_twice_adds_nothing_the_second_time(string $page, string $relation, int $count): void
    {
        $this->travelTo('2026-12-27');
        $this->company->update(['business_type' => BusinessType::Retail]);
        $rows = $this->suggested($page);

        $this->assertCount($count, $rows);
        $this->assertSame(0, $this->company->{$relation}()->count(), 'Showing presets must not store them.');

        $this->post(route("company.{$page}.presets"), ['rows' => $rows])
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $this->assertSame($count, $this->company->{$relation}()->count());
        $this->assertSame([], $this->suggested($page));

        $this->post(route("company.{$page}.presets"), ['rows' => $rows])
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'info');
        $this->assertSame($count, $this->company->{$relation}()->count());
        $this->assertSame(0, $this->otherCompany->{$relation}()->count());
    }

    public function test_every_business_type_has_presets_that_pass_validation(): void
    {
        foreach (BusinessType::cases() as $type) {
            $company = Company::factory()->ownedBy($user = User::factory()->create())->create();
            $company->update(['business_type' => $type]);
            $this->actingAs($user);

            foreach (['positions', 'departments', 'work-shifts'] as $page) {
                if (($rows = $this->suggested($page)) !== []) {
                    $this->post(route("company.{$page}.presets"), ['rows' => $rows])->assertSessionHasNoErrors();
                }
            }

            $this->assertGreaterThan(5, $company->positions()->count(), $type->value);
            $this->assertGreaterThan(1, $company->workShifts()->count(), $type->value);
        }
    }

    public function test_only_the_selected_rows_are_saved_with_their_edits(): void
    {
        [$first, $second] = $this->suggested('departments');

        $this->post(route('company.departments.presets'), ['rows' => [[...$second, 'name' => 'Selling', 'code' => 'SELL', 'company_id' => $this->otherCompany->id]]])
            ->assertSessionHasNoErrors();

        $department = $this->company->departments()->sole();
        $this->assertSame(['Selling', 'SELL'], [$department->name, $department->code]);

        // The renamed one is not suggested again, the unselected one is.
        $keys = array_column($this->suggested('departments'), 'key');
        $this->assertContains($first['key'], $keys);
        $this->assertNotContains($second['key'], $keys);
    }

    public function test_a_wrong_edit_saves_nothing_and_names_the_row(): void
    {
        $rows = array_slice($this->suggested('salary-grades'), 0, 2);
        $rows[1]['max_monthly_pay'] = '1';

        $this->post(route('company.salary-grades.presets'), ['rows' => $rows])
            ->assertSessionHasErrors('rows.1.max_monthly_pay')->assertSessionDoesntHaveErrors('rows.0.max_monthly_pay');
        $this->assertSame(0, $this->company->salaryGrades()->count());

        $shifts = $this->suggested('work-shifts');
        $this->post(route('company.work-shifts.presets'), ['rows' => [[...$shifts[0], 'work_days' => 'x']]])
            ->assertSessionHasErrors('rows.0.work_days');
        $this->post(route('company.departments.presets'), ['rows' => [['key' => 'made-up', 'name' => 'A']]])->assertSessionHasErrors('rows.0.key');
        $this->post(route('company.departments.presets'), [])->assertSessionHasErrors('rows');
    }

    public function test_records_typed_by_hand_are_kept_and_not_suggested(): void
    {
        $this->travelTo('2026-12-27');
        $this->company->departments()->create(['name' => 'finance', 'code' => 'F1', 'is_active' => true]);
        Holiday::factory()->for($this->company)->create(['name' => 'christmas day', 'date' => '2026-12-25']);
        LeaveType::factory()->for($this->company)->create(['name' => 'Company sick leave', 'code' => 'sl']);

        $this->assertNotContains('finance', array_column($this->suggested('departments'), 'key'));
        $this->assertCount(20, $this->suggested('holidays'));
        $this->assertNotContains('sick', array_column($this->suggested('leave-types'), 'key'));
        $this->assertSame('F1', $this->company->departments()->sole()->code);
    }

    public function test_positions_bring_the_departments_and_grades_they_need(): void
    {
        $sales = $this->company->departments()->create(['name' => 'Sales', 'is_active' => true]);
        $rows = collect($this->suggested('positions'))->keyBy('key');

        $this->assertSame($sales->id, $rows['sales-representative']['department_id']);
        $this->assertSame('preset:finance', $rows['bookkeeper']['department_id']);

        $this->post(route('company.positions.presets'), ['rows' => [$rows['sales-representative'], $rows['bookkeeper']]])->assertSessionHasNoErrors();

        $this->assertSame(['Finance', 'Sales'], $this->company->departments()->orderBy('name')->pluck('name')->all());
        $this->assertSame(['Skilled staff'], $this->company->salaryGrades()->pluck('name')->all());
    }

    public function test_a_failed_position_does_not_leave_its_department_behind(): void
    {
        $row = $this->suggested('positions')[0];

        $this->post(route('company.positions.presets'), ['rows' => [[...$row, 'title' => '']]])->assertSessionHasErrors('rows.0.title');
        $this->assertSame(0, $this->company->departments()->count());
        $this->assertSame(0, $this->company->salaryGrades()->count());
    }

    public function test_positions_cannot_use_a_department_of_another_company(): void
    {
        $foreign = $this->otherCompany->departments()->create(['name' => 'Theirs', 'is_active' => true]);
        $row = $this->suggested('positions')[0];

        $this->post(route('company.positions.presets'), ['rows' => [[...$row, 'department_id' => $foreign->id]]])
            ->assertSessionHasErrors('rows.0.department_id');
        $this->assertSame(0, $this->company->positions()->count());
    }

    public function test_only_the_owner_can_save_presets(): void
    {
        $member = User::factory()->create();
        $member->forceFill(['company_id' => $this->company->id])->save();

        $this->actingAs($member)->post(route('company.departments.presets'), ['rows' => [['key' => 'finance']]])->assertForbidden();
        $this->assertSame(0, $this->company->departments()->count());
    }

    public function test_years_that_are_not_proclaimed_have_no_presets(): void
    {
        $this->get(route('company.holidays.index', ['year' => 2028]))->assertInertia(
            fn (Assert $page) => $page->where('presets', [])->where('proclamation', null),
        );
        $this->get(route('company.holidays.index', ['year' => 2027]))->assertInertia(
            fn (Assert $page) => $page->has('presets', 19)->has('proclamation.missing', 2),
        );
        $this->assertNotContains("Eid'l Fitr", array_column(PhilippineHolidays::forYear(2027), 'name'));
    }

    public function test_a_finished_step_offers_the_next_one(): void
    {
        $this->get(route('company.departments.index'))->assertInertia(fn (Assert $page) => $page->where('setupNext', null));

        $this->post(route('company.departments.presets'), ['rows' => $this->suggested('departments')]);

        $this->get(route('company.departments.index'))->assertInertia(
            fn (Assert $page) => $page->where('setupNext.action', 'Add positions')->where('setupNext.href', '/company/positions'),
        );
    }

    public function test_national_dates_fall_on_the_proclaimed_weekdays(): void
    {
        foreach ([2026, 2027] as $year) {
            $days = collect(PhilippineHolidays::forYear($year));
            $weekday = fn (string $key) => date('l', (int) strtotime($days->firstWhere('key', "{$year}-{$key}")['date']));

            $this->assertSame('Thursday', $weekday('maundy-thursday'));
            $this->assertSame('Friday', $weekday('good-friday'));
            $this->assertSame('Saturday', $weekday('black-saturday'));
            $this->assertSame('Monday', $weekday('national-heroes'));
            $this->assertSame($days->count(), $days->pluck('key')->unique()->count());
            $this->assertSame($days->pluck('date')->sort()->values()->all(), $days->pluck('date')->all());
        }
    }

    public function test_holidays_are_listed_by_year_and_type(): void
    {
        Holiday::factory()->for($this->company)->create(['date' => '2026-01-01']);
        Holiday::factory()->for($this->company)->create(['date' => '2026-12-31', 'type' => HolidayType::SpecialWorking]);
        Holiday::factory()->for($this->company)->create(['date' => '2027-01-01']);

        $this->get(route('company.holidays.index', ['year' => 2026]))->assertInertia(
            fn (Assert $page) => $page->has('holidays.data', 2)->where('yearTotal', 2),
        );
        $this->get(route('company.holidays.index', ['year' => 2026, 'type' => 'special_working']))->assertInertia(
            fn (Assert $page) => $page->has('holidays.data', 1)->where('holidays.data.0.date', '2026-12-31')->where('yearTotal', 2),
        );
    }
}
