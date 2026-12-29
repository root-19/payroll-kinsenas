<?php

namespace Tests\Feature;

use App\Enums\EmployeeStatus;
use App\Enums\HolidayType;
use App\Enums\PayFrequency;
use App\Enums\SalaryType;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PayrollSchedule;
use App\Models\Position;
use App\Models\User;
use App\Support\Attendance\DaySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        // 10:00 AM on 27 December in Manila.
        $this->travelTo(CarbonImmutable::parse('2026-12-27 02:00:00', 'UTC'));
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_user_without_a_company_sees_an_empty_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('setup.0.key', 'profile')->where('setup.0.done', false)
                ->where('payroll.headcount', 0)->where('payroll.net', '0.00')->has('payroll.employees', 0)
                ->where('nextPayday', null)->has('cutoffs', 0)->has('holidays', 0)->has('paydays', 0),
        );
    }

    public function test_it_counts_todays_attendance_once_something_is_recorded(): void
    {
        $this->signInAsOwner();
        $people = Employee::factory()->count(5)->create(['company_id' => $this->company->id]);
        $shift = new DaySchedule(startsAt: '08:00', endsAt: '17:00', breakMinutes: 60);
        $record = fn (Employee $employee, string $date, array $entry) => (new AttendanceRecord)
            ->fill(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'work_date' => $date])
            ->enter($shift, $entry)->save();

        $record($people[0], '2026-12-26', ['status' => 'absent']);
        $record(Employee::factory()->create(), '2026-12-27', ['status' => 'absent']);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('attendance', null));

        $record($people[0], '2026-12-27', ['status' => 'present', 'time_in' => '08:00']);
        $record($people[1], '2026-12-27', ['status' => 'present', 'time_in' => '09:00']);
        $record($people[2], '2026-12-27', ['status' => 'absent']);
        $record($people[3], '2026-12-27', ['status' => 'on_leave']);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where(
            'attendance', ['present' => 1, 'late' => 1, 'absent' => 1, 'onLeave' => 1, 'off' => 0, 'total' => 5],
        ));
    }

    public function test_a_company_without_a_schedule_or_employees_sees_zeros(): void
    {
        $this->signInAsOwner();

        $this->get(route('dashboard'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('setup.0.done', true)->where('setup.1.done', false)
                ->where('payroll.gross', '0.00')->where('nextPayday', null)->has('cutoffs', 0),
        );
    }

    public function test_pay_is_estimated_from_the_basic_pay_of_active_employees(): void
    {
        $this->signInAsOwner();
        PayrollSchedule::factory()->for($this->company)->create();
        $position = Position::factory()->for($this->company)
            ->for(Department::factory()->for($this->company))->create(['title' => 'Store manager']);

        $this->employee(['first_name' => 'Ana', 'last_name' => 'Abad', 'basic_pay' => '45000', 'position_id' => $position->id]);
        // 700 x 305.5 / 12 = 17,820.83
        $this->employee(['last_name' => 'Bello', 'basic_pay' => '700', 'salary_type' => SalaryType::Daily, 'work_days_per_year' => '305.5']);
        $this->employee(['status' => EmployeeStatus::Resigned]);
        $this->employee([])->delete();
        Employee::factory()->create(['basic_pay' => '99999']);

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('payroll.headcount', 2)
                ->where('payroll.gross', '62820.83')
                ->where('payroll.deductions', '8213.92')
                ->where('payroll.net', '54606.91')
                ->has('payroll.employees', 2)
                ->where('payroll.employees.0.name', 'Ana Abad')
                ->where('payroll.employees.0.initials', 'AA')
                ->where('payroll.employees.0.position', 'Store manager')
                ->where('payroll.employees.0.pay.withholdingTax', '3593.40')
                ->where('payroll.employees.1.pay.net', '16275.31')
                ->where('cutoffs.0.net', '27303.46')->where('cutoffs.1.net', '27303.45'),
        );
    }

    public function test_daily_pay_uses_the_days_per_year_of_the_company(): void
    {
        $this->signInAsOwner();
        $this->company->forceFill(['work_days_per_year' => '261'])->save();
        $this->employee(['basic_pay' => '800', 'salary_type' => SalaryType::Daily]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('payroll.gross', '17400.00'));
    }

    public function test_it_lists_five_employees_without_a_query_for_each(): void
    {
        $this->signInAsOwner();
        $this->employee([]);
        $queries = fn (): int => count(DB::getQueryLog());

        DB::enableQueryLog();
        $this->get(route('dashboard'))->assertOk();
        $withOne = $queries();

        foreach (range(1, 9) as $number) {
            $this->employee(['last_name' => "Cruz {$number}"]);
        }

        DB::flushQueryLog();
        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('payroll.headcount', 10)->has('payroll.employees', 5),
        );
        $this->assertLessThanOrEqual($withOne, $queries());
    }

    public function test_government_and_bank_numbers_are_never_sent(): void
    {
        $this->signInAsOwner();
        $private = [
            'tin' => '111222333', 'sss_number' => '3344455566', 'philhealth_number' => '120304050607',
            'pagibig_number' => '121314151617', 'bank_account_number' => '9988776655', 'email' => 'private@example.test',
        ];
        $this->employee($private);

        $response = $this->get(route('dashboard'))->assertOk();

        foreach ($private as $value) {
            $response->assertDontSee($value);
        }
    }

    public function test_pay_is_hidden_from_people_who_do_not_own_the_company(): void
    {
        $this->signInAsOwner();
        $this->employee(['basic_pay' => '45000']);
        PayrollSchedule::factory()->for($this->company)->create();
        $member = User::factory()->create();
        $member->company()->associate($this->company)->save();

        $this->actingAs($member)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('payroll', null)->where('setup', null)
                ->where('cutoffs.0.net', null)->where('nextPayday.payday', '2026-12-31'),
        );
    }

    public function test_the_calendar_covers_this_year_and_next_year_of_the_company(): void
    {
        $this->signInAsOwner();
        PayrollSchedule::factory()->for($this->company)->create();

        foreach (['2025-12-31', '2026-01-01', '2026-12-31', '2027-01-15', '2027-12-31', '2028-01-01'] as $date) {
            Holiday::factory()->for($this->company)->create(['date' => $date, 'name' => $date]);
        }

        Holiday::factory()->create(['date' => '2026-12-28']);

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('holidays', fn ($holidays) => $holidays->pluck('name')->all() === ['2026-01-01', '2026-12-31', '2027-01-15', '2027-12-31'])
                ->where('holidays.0.type', 'regular')->where('holidays.0.typeLabel', 'Regular holiday')
                // 31 December and 15 January are holidays, so pay comes earlier.
                ->where('nextPayday.payday', '2026-12-30')
                ->where('nextPayday.movedFor', '2026-12-31')
                ->where('paydays', fn ($paydays) => $paydays->contains('2027-01-14')
                    && ! $paydays->contains('2027-01-15')
                    && $paydays->first() === '2026-01-15'
                    && $paydays->last() === '2027-12-30'),
        );
    }

    public function test_a_special_working_day_does_not_move_a_payday(): void
    {
        $this->signInAsOwner();
        PayrollSchedule::factory()->for($this->company)->create();
        Holiday::factory()->for($this->company)->create(['date' => '2026-12-31', 'type' => HolidayType::SpecialWorking]);

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('nextPayday.payday', '2026-12-31')->where('nextPayday.movedFor', null),
        );
    }

    public function test_the_next_payday_can_be_in_the_next_year(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 17:00:00', 'UTC')); // 1 January in Manila
        $this->signInAsOwner();
        PayrollSchedule::factory()->for($this->company)->create();

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('today', '2027-01-01')->where('nextPayday.payday', '2027-01-15'),
        );
    }

    public function test_a_weekly_month_is_not_split_into_shares(): void
    {
        $this->signInAsOwner();
        $this->employee([]);
        PayrollSchedule::factory()->for($this->company)->create([
            'frequency' => PayFrequency::Weekly, 'cutoff_weekday' => 5, 'pay_weekday' => 5,
        ]);

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->has('cutoffs', 4)->where('cutoffs.0.payday', '2026-12-04')->where('cutoffs.0.net', null)
                ->where('nextPayday.payday', '2027-01-01'),
        );
    }

    private function signInAsOwner(): void
    {
        $this->user = User::factory()->create();
        $this->company = Company::factory()->ownedBy($this->user)->create();
        $this->actingAs($this->user);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function employee(array $values): Employee
    {
        return Employee::factory()->for($this->company)->create($values);
    }
}
