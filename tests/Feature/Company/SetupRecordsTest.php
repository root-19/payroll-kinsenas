<?php

namespace Tests\Feature\Company;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\SalaryGrade;
use App\Models\User;
use App\Models\WorkShift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Behaviour shared by the six setup lists.
 */
class SetupRecordsTest extends CompanyTestCase
{
    /**
     * @return array<string, array{class-string<Model>, string, string, string, array<string, mixed>}>
     */
    public static function resources(): array
    {
        return [
            'departments' => [Department::class, 'departments', 'departments', 'name', ['name' => 'Finance', 'code' => 'FIN', 'description' => 'Books', 'is_active' => true]],
            'positions' => [Position::class, 'positions', 'positions', 'title', ['title' => 'Cashier', 'is_active' => true]],
            'salary grades' => [SalaryGrade::class, 'salary-grades', 'salaryGrades', 'name', ['name' => 'Grade 1', 'code' => 'G1', 'min_monthly_pay' => '18000.50', 'max_monthly_pay' => '25000.00', 'is_active' => true]],
            'work shifts' => [WorkShift::class, 'work-shifts', 'workShifts', 'name', ['name' => 'Day', 'starts_at' => '08:00', 'ends_at' => '17:00', 'break_minutes' => 60, 'grace_minutes' => 5, 'work_days' => [1, 2, 3], 'is_active' => true]],
            'holidays' => [Holiday::class, 'holidays', 'holidays', 'name', ['name' => 'Araw ng Maynila', 'date' => '2026-06-24', 'type' => 'special_non_working']],
            'leave types' => [LeaveType::class, 'leave-types', 'leaveTypes', 'name', ['name' => 'Birthday Leave', 'code' => 'BL', 'days_per_year' => '1.50', 'is_paid' => true, 'notes' => null, 'is_active' => true]],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(string $model, array $data): array
    {
        return $model === Position::class
            ? [...$data, 'department_id' => Department::factory()->for($this->company)->create()->id]
            : $data;
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function record(string $model, object $company): Model
    {
        return $model::factory()->for($company)->create($model === Holiday::class ? ['date' => now()->year.'-05-05'] : []);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_a_record_can_be_added_changed_and_deleted(string $model, string $route, string $prop, string $label, array $data): void
    {
        $data = $this->payload($model, $data);

        // A company_id from the browser is ignored.
        $this->post(route("company.{$route}.store"), [...$data, 'company_id' => $this->otherCompany->id])
            ->assertSessionHasNoErrors()->assertRedirect();

        $record = $model::query()->sole();
        $this->assertSame($this->company->id, $record->company_id);

        foreach ($data as $key => $value) {
            $actual = $record->getAttribute($key);
            $this->assertEquals($value, $actual instanceof \BackedEnum ? $actual->value : $actual, $key);
        }

        $this->put(route("company.{$route}.update", $record), [...$data, $label => 'Renamed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $record->refresh()->getAttribute($label));

        $this->delete(route("company.{$route}.destroy", $record))->assertRedirect();
        $this->assertModelMissing($record);
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_required_fields_are_checked(string $model, string $route, string $prop, string $label): void
    {
        $this->post(route("company.{$route}.store"), [])->assertSessionHasErrors($label);
        $this->assertDatabaseCount($model, 0);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_duplicates_are_refused_only_within_the_company(string $model, string $route, string $prop, string $label, array $data): void
    {
        $data = $this->payload($model, $data);
        $model::factory()->for($this->otherCompany)->create([
            $label => $data[$label],
            ...($model === Holiday::class ? ['date' => $data['date']] : []),
        ]);

        $this->post(route("company.{$route}.store"), $data)->assertSessionHasNoErrors();
        $this->post(route("company.{$route}.store"), $data)->assertSessionHasErrors($label);

        // Saving a record without renaming it is fine.
        $record = $model::query()->where('company_id', $this->company->id)->sole();
        $this->put(route("company.{$route}.update", $record), $data)->assertSessionHasNoErrors();
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_records_of_another_company_are_out_of_reach(string $model, string $route, string $prop, string $label, array $data): void
    {
        $own = $this->record($model, $this->company);
        $other = $this->record($model, $this->otherCompany);
        $data = $this->payload($model, $data);

        $this->get(route("company.{$route}.index"))->assertInertia(
            fn (Assert $page) => $page->has("{$prop}.data", 1)->where("{$prop}.data.0.id", $own->getKey()),
        );
        $this->put(route("company.{$route}.update", $other), $data)->assertNotFound();
        $this->delete(route("company.{$route}.destroy", $other))->assertNotFound();
        $this->assertSame($other->getAttribute($label), $other->refresh()->getAttribute($label));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_lists_search_sort_and_paginate(string $model, string $route, string $prop, string $label): void
    {
        $dates = fn (int $i): array => $model === Holiday::class ? ['date' => now()->year.sprintf('-01-%02d', $i)] : [];

        foreach (range(1, 17) as $i) {
            $model::factory()->for($this->company)->create([$label => sprintf('Item %02d', $i), ...$dates($i)]);
        }
        $model::factory()->for($this->company)->create([$label => '100% match', ...$dates(18)]);

        $this->get(route("company.{$route}.index", ['sort' => $label, 'direction' => 'desc']))->assertInertia(
            fn (Assert $page) => $page->component("company/{$route}")->has("{$prop}.data", 15)->where("{$prop}.total", 18)
                ->where("{$prop}.data.0.{$label}", 'Item 17'),
        );
        // A percent sign is text, not a wildcard.
        $this->get(route("company.{$route}.index", ['search' => '0%']))->assertInertia(
            fn (Assert $page) => $page->has("{$prop}.data", 1)->where("{$prop}.data.0.{$label}", '100% match'),
        );
        // A page past the end shows the last one, and an unknown sort is ignored.
        $this->get(route("company.{$route}.index", ['page' => 9, 'sort' => 'password']))->assertInertia(
            fn (Assert $page) => $page->has("{$prop}.data", 3)->where("{$prop}.current_page", 2),
        );
        $this->get(route("company.{$route}.index").'?search[]=x&sort[]=y')->assertOk();
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_guests_and_users_without_a_company_are_sent_away(string $model, string $route): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route("company.{$route}.index"))->assertRedirect(route('company.profile.edit'));
        $this->post(route("company.{$route}.store"), [])->assertRedirect(route('company.profile.edit'));

        auth()->logout();
        $this->get(route("company.{$route}.index"))->assertRedirect(route('login'));
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('resources', validateArgumentCount: false)]
    public function test_members_who_do_not_own_the_company_cannot_open_setup(string $model, string $route): void
    {
        $member = User::factory()->create();
        $member->company()->associate($this->company)->save();

        $this->actingAs($member)->get(route("company.{$route}.index"))->assertForbidden();
        $this->post(route("company.{$route}.store"), [])->assertForbidden();
    }

    public function test_status_filter(): void
    {
        Department::factory()->for($this->company)->create(['name' => 'Open']);
        Department::factory()->for($this->company)->create(['name' => 'Closed', 'is_active' => false]);

        foreach (['active' => 'Open', 'inactive' => 'Closed'] as $status => $name) {
            $this->get(route('company.departments.index', ['status' => $status]))->assertInertia(
                fn (Assert $page) => $page->has('departments.data', 1)->where('departments.data.0.name', $name),
            );
        }
    }

    public function test_departments_and_salary_grades_in_use_cannot_be_deleted(): void
    {
        $department = Department::factory()->for($this->company)->create();
        $grade = SalaryGrade::factory()->for($this->company)->create();
        Position::factory()->for($this->company)->create(['department_id' => $department->id, 'salary_grade_id' => $grade->id]);

        $this->delete(route('company.departments.destroy', $department))
            ->assertInertiaFlash('toast.type', 'error');
        $this->delete(route('company.salary-grades.destroy', $grade))
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertModelExists($department);
        $this->assertModelExists($grade);
    }

    public function test_positions_only_accept_departments_and_grades_of_the_company(): void
    {
        $payload = ['title' => 'Driver', 'is_active' => true];

        $this->post(route('company.positions.store'), [
            ...$payload,
            'department_id' => Department::factory()->for($this->otherCompany)->create()->id,
            'salary_grade_id' => SalaryGrade::factory()->for($this->otherCompany)->create()->id,
        ])->assertSessionHasErrors(['department_id', 'salary_grade_id']);

        $inactive = Department::factory()->for($this->company)->create(['is_active' => false]);
        $this->post(route('company.positions.store'), [...$payload, 'department_id' => $inactive->id])
            ->assertSessionHasErrors('department_id');

        // A position keeps a department that was set to inactive later.
        $position = Position::factory()->for($this->company)->create(['department_id' => $inactive->id]);
        $this->put(route('company.positions.update', $position), [...$payload, 'department_id' => $inactive->id])
            ->assertSessionHasNoErrors();
    }

    public function test_position_choices_and_filter_stay_within_the_company(): void
    {
        Department::factory()->for($this->otherCompany)->create();
        SalaryGrade::factory()->for($this->otherCompany)->create();
        $position = Position::factory()->for($this->company)->create();
        Position::factory()->for($this->company)->create();

        $this->get(route('company.positions.index', ['department' => $position->department_id]))->assertInertia(
            fn (Assert $page) => $page->has('departments', 2)->has('salaryGrades', 0)->has('positions.data', 1),
        );
    }

    public function test_salary_grade_amounts(): void
    {
        $this->post(route('company.salary-grades.store'), [
            'name' => 'A', 'min_monthly_pay' => '30,000', 'max_monthly_pay' => '20,000', 'is_active' => true,
        ])->assertSessionHasErrors('max_monthly_pay');
        $this->post(route('company.salary-grades.store'), [
            'name' => 'A', 'min_monthly_pay' => '20,000.255', 'max_monthly_pay' => '3,00', 'is_active' => true,
        ])->assertSessionHasErrors(['min_monthly_pay', 'max_monthly_pay']);
        $this->post(route('company.salary-grades.store'), [
            'name' => 'A', 'min_monthly_pay' => '20,000.25', 'max_monthly_pay' => '20,000.25', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('20000.25', SalaryGrade::query()->sole()->min_monthly_pay);
    }

    public function test_overnight_shifts_and_paid_hours(): void
    {
        $night = WorkShift::factory()->for($this->company)->create(['starts_at' => '22:00', 'ends_at' => '06:00', 'break_minutes' => 60]);

        $this->get(route('company.work-shifts.index'))->assertInertia(
            fn (Assert $page) => $page->where('workShifts.data.0.paid_minutes', 420)->where('workShifts.data.0.is_overnight', true),
        );

        $payload = ['name' => 'X', 'starts_at' => '22:00', 'ends_at' => '02:00', 'break_minutes' => 240, 'grace_minutes' => 0, 'work_days' => [1], 'is_active' => true];
        $this->put(route('company.work-shifts.update', $night), $payload)->assertSessionHasErrors('break_minutes');
        $this->put(route('company.work-shifts.update', $night), [...$payload, 'break_minutes' => 30, 'ends_at' => '22:00'])->assertSessionHasErrors('ends_at');
        $this->put(route('company.work-shifts.update', $night), [...$payload, 'break_minutes' => 30, 'work_days' => []])->assertSessionHasErrors('work_days');
        $this->put(route('company.work-shifts.update', $night), [...$payload, 'break_minutes' => 30, 'work_days' => [8]])->assertSessionHasErrors('work_days.0');
        $this->put(route('company.work-shifts.update', $night), [...$payload, 'break_minutes' => 30])->assertSessionHasNoErrors();
    }

    public function test_an_assigned_work_shift_cannot_be_deleted(): void
    {
        // Stands in for the attendance table: only the shift matters here.
        Schema::dropIfExists('shift_assignments');
        Schema::create('shift_assignments', fn (Blueprint $table) => $table->unsignedBigInteger('work_shift_id'));

        [$assigned, $free] = WorkShift::factory()->for($this->company)->count(2)->create()->all();
        DB::table('shift_assignments')->insert(['work_shift_id' => $assigned->id]);

        $this->delete(route('company.work-shifts.destroy', $assigned))->assertInertiaFlash('toast.type', 'error');
        $this->delete(route('company.work-shifts.destroy', $free))->assertInertiaFlash('toast.type', 'success');

        $this->assertSame([$assigned->id], $this->company->workShifts()->pluck('id')->all());
    }
}
