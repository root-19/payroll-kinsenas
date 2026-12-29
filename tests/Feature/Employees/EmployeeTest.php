<?php

namespace Tests\Feature\Employees;

use App\Enums\EmployeeStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\SalaryGrade;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

class EmployeeTest extends EmployeeTestCase
{
    public function test_guests_and_users_without_a_company_are_sent_away(): void
    {
        $this->actingAs(User::factory()->create())->get(route('employees.index'))->assertRedirect(route('company.profile.edit'));

        auth()->logout();
        $this->get(route('employees.index'))->assertRedirect(route('login'));
    }

    public function test_members_who_do_not_own_the_company_have_no_access(): void
    {
        $member = User::factory()->create();
        $member->company()->associate($this->company)->save();

        $this->actingAs($member)->get(route('employees.index'))->assertForbidden();
        $this->get(route('employees.export'))->assertForbidden();
    }

    public function test_an_employee_can_be_added_with_only_the_required_details(): void
    {
        $this->post(route('employees.store'), $this->form(['company_id' => $this->otherCompany->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('employees.show', $employee = Employee::query()->sole()));

        $this->assertSame($this->company->id, $employee->company_id);
        $this->assertSame('25000.50', $employee->basic_pay);

        $this->get(route('employees.show', $employee))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('employees/show')
            ->where('employee.rates', ['monthly' => '25000.50', 'daily' => '958.49', 'hourly' => '119.81'])
            ->has('missing', 7));
    }

    public function test_an_employee_can_be_edited_and_deleted(): void
    {
        [$department, $position] = $this->job();
        $employee = $this->employee(['employee_number' => 'A-1', 'tin' => '123456789']);

        $this->post(route('employees.update', $employee), $this->form([
            'employee_number' => 'A-1', 'department_id' => $department->id, 'position_id' => $position->id,
            'sss_number' => '03-1234567-8',
        ]))->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertSame('Ana', $employee->first_name);
        $this->assertSame($position->id, $employee->position_id);
        $this->assertSame('0312345678', $employee->sss_number);
        $this->assertSame('123456789', $employee->tin, 'A number that was not sent keeps its value.');

        $this->post(route('employees.update', $employee), $this->form(['employee_number' => 'A-1', 'tin' => '']));
        $this->assertNull($employee->refresh()->tin);

        $this->delete(route('employees.destroy', $employee))->assertRedirect(route('employees.index'));
        $this->assertSoftDeleted($employee);
        $this->get(route('employees.show', $employee))->assertNotFound();

        // The ID can be used again.
        $this->post(route('employees.store'), $this->form(['employee_number' => 'A-1']))->assertSessionHasNoErrors();
    }

    public function test_the_form_is_checked(): void
    {
        $this->post(route('employees.store'), [])->assertSessionHasErrors([
            'employee_number', 'first_name', 'last_name', 'date_hired', 'employment_status', 'status', 'salary_type', 'basic_pay',
        ]);

        $this->post(route('employees.store'), $this->form([
            'employee_number' => 'A~1', 'date_hired' => '2025-02-30', 'employment_status' => 'boss', 'salary_type' => 'yearly',
            'basic_pay' => '0', 'work_days_per_year' => '100', 'email' => 'x', 'phone' => 'none', 'zip_code' => '1',
            'tin' => '12', 'sss_number' => '123', 'philhealth_number' => '123', 'pagibig_number' => 'abc', 'bank_account_number' => '1',
        ]))->assertSessionHasErrors([
            'employee_number', 'date_hired', 'employment_status', 'salary_type', 'basic_pay', 'work_days_per_year', 'email',
            'phone', 'zip_code', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'bank_account_number',
        ]);

        $this->assertSame(0, Employee::query()->count());
    }

    public function test_employee_ids_are_unique_within_a_company_only(): void
    {
        Employee::factory()->create(['company_id' => $this->otherCompany->id, 'employee_number' => 'EMP-0001']);

        $this->post(route('employees.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('employees.store'), $this->form())->assertSessionHasErrors('employee_number');
    }

    public function test_the_next_employee_id_follows_the_last_one(): void
    {
        $next = fn (string $number) => $this->get(route('employees.create'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('defaults.employee_number', $number));

        $next('EMP-0001');
        $this->employee(['employee_number' => 'KIN-2026-100']);
        $this->employee(['employee_number' => 'KIN-2026-099']);
        $next('KIN-2026-101');
    }

    public function test_the_position_must_belong_to_the_chosen_department_of_the_company(): void
    {
        [$department, $position] = $this->job();
        [$elsewhere] = $this->job('Sales', 'Agent');
        $foreignDepartment = Department::factory()->create(['company_id' => $this->otherCompany->id]);
        $foreignPosition = Position::factory()->create(['company_id' => $this->otherCompany->id, 'department_id' => $foreignDepartment->id]);

        $save = fn (?int $department, ?int $position) => $this->post(route('employees.store'), $this->form([
            'department_id' => $department, 'position_id' => $position,
        ]));

        $save($elsewhere->id, $position->id)->assertSessionHasErrors('position_id');
        $save(null, $position->id)->assertSessionHasErrors('position_id');
        $save($foreignDepartment->id, $foreignPosition->id)->assertSessionHasErrors(['department_id', 'position_id']);
        $save($department->id, $position->id)->assertSessionHasNoErrors();
    }

    public function test_leaving_needs_an_end_date_and_returning_clears_it(): void
    {
        $employee = $this->employee(['date_hired' => '2025-02-03']);
        $change = fn (array $data) => $this->patch(route('employees.status.update', $employee), $data);

        $change(['status' => 'resigned'])->assertSessionHasErrors('end_date');
        $change(['status' => 'resigned', 'end_date' => '2025-01-01'])->assertSessionHasErrors('end_date');
        $change(['status' => 'resigned', 'end_date' => '2026-06-30'])->assertSessionHasNoErrors();
        $this->assertSame('2026-06-30', $employee->refresh()->end_date?->toDateString());

        $change(['status' => 'active', 'end_date' => '2026-06-30'])->assertSessionHasNoErrors();
        $this->assertNull($employee->refresh()->end_date);
        $this->assertSame(EmployeeStatus::Active, $employee->status);
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        [$department, $position] = $this->job();
        [$sales] = $this->job('Sales', 'Agent');
        $this->employee(['first_name' => 'Juan', 'last_name' => 'Cruz', 'employee_number' => 'A-1', 'department_id' => $department->id, 'position_id' => $position->id]);
        $this->employee(['first_name' => 'Juana', 'last_name' => 'Abad', 'employee_number' => 'B-2', 'employment_status' => 'part_time']);
        $this->employee(['first_name' => 'Pedro', 'last_name' => 'Cruz', 'employee_number' => 'C-3', 'status' => 'resigned', 'end_date' => '2026-01-01']);
        Employee::factory()->create(['company_id' => $this->otherCompany->id, 'last_name' => 'Cruz']);

        $expect = fn (array $query, array $numbers) => $this->get(route('employees.index', $query))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('employees/index')
                ->where('employees.data', fn ($rows) => collect($rows)->pluck('employee_number')->all() === $numbers));

        $expect([], ['B-2', 'A-1']);
        $expect(['status' => 'any'], ['B-2', 'A-1', 'C-3']);
        $expect(['status' => 'resigned'], ['C-3']);
        $expect(['search' => 'juan cruz'], ['A-1']);
        $expect(['search' => 'Cruz, Juan'], ['A-1']);
        $expect(['search' => 'b-2'], ['B-2']);
        $expect(['search' => '%'], []);
        $expect(['department' => $department->id], ['A-1']);
        $expect(['department' => $department->id, 'position' => $position->id], ['A-1']);
        $expect(['department' => $sales->id, 'position' => $position->id], []);
        $expect(['employment' => 'part_time'], ['B-2']);
        $expect(['sort' => 'employee_number', 'direction' => 'desc'], ['B-2', 'A-1']);
        $expect(['sort' => 'basic_pay', 'search' => ['x']], ['B-2', 'A-1']);
    }

    public function test_the_list_has_no_pay_or_private_numbers(): void
    {
        $this->employee(['tin' => '987654321', 'bank_account_number' => '55512345678', 'basic_pay' => '43210.00', 'bank_name' => 'BPI']);

        $content = (string) $this->get(route('employees.index'))->getContent();

        foreach (['987654321', '4321"', '5678', '43210', 'BPI', 'basic_pay'] as $private) {
            $this->assertStringNotContainsString($private, $content);
        }
    }

    public function test_private_numbers_are_encrypted_and_shown_only_when_asked_for(): void
    {
        $this->post(route('employees.store'), $this->form([
            'tin' => '123-456-789-000', 'sss_number' => '0312345678', 'philhealth_number' => '12-345678901-2',
            'pagibig_number' => '1234 5678 9012', 'bank_account_number' => '0011-2233-44',
        ]))->assertSessionHasNoErrors();

        $employee = Employee::query()->sole();
        $row = (array) DB::table('employees')->first();

        foreach (['tin' => '123456789000', 'sss_number' => '0312345678', 'philhealth_number' => '123456789012', 'pagibig_number' => '123456789012', 'bank_account_number' => '0011223344'] as $field => $number) {
            $this->assertSame($number, $employee->{$field});
            $this->assertStringNotContainsString($number, (string) $row[$field]);
        }

        foreach (['employees.show', 'employees.edit'] as $route) {
            $this->get(route($route, $employee))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('employee.numbers.tin', '•••• 9000'))
                ->assertDontSee('123456789')->assertDontSee('0011223344');
        }

        $this->getJson(route('employees.numbers', $employee))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson([
                'tin' => '123-456-789-000', 'sss_number' => '03-1234567-8', 'philhealth_number' => '12-345678901-2',
                'pagibig_number' => '1234-5678-9012', 'bank_account_number' => '0011223344',
            ]);
    }

    public function test_photos_are_private_and_replaced_files_are_removed(): void
    {
        Storage::fake('local');

        $this->post(route('employees.store'), $this->form(['photo' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')]))
            ->assertSessionHasErrors('photo');
        $this->post(route('employees.store'), $this->form(['photo' => $this->photo('a.png')->size(2000)]))
            ->assertSessionHasErrors('photo');
        $this->post(route('employees.store'), $this->form(['photo' => $this->photo('a.png')]))
            ->assertSessionHasNoErrors();

        $employee = Employee::query()->sole();
        $first = (string) $employee->photo_path;
        $this->get(route('employees.photo', $employee))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->post(route('employees.update', $employee), $this->form(['photo' => $this->photo('b.png')]));
        $second = (string) $employee->refresh()->photo_path;
        Storage::disk('local')->assertMissing($first)->assertExists($second);

        $this->actingAs($this->otherCompany->owner)->get(route('employees.photo', $employee))->assertNotFound();
        $this->actingAs($this->user);

        $this->post(route('employees.update', $employee), $this->form(['remove_photo' => true]));
        Storage::disk('local')->assertMissing($second);
        $this->get(route('employees.photo', $employee))->assertNotFound();
    }

    public function test_employees_of_another_company_cannot_be_reached(): void
    {
        $foreign = Employee::factory()->create(['company_id' => $this->otherCompany->id, 'first_name' => 'Hidden']);

        $this->get(route('employees.show', $foreign))->assertNotFound();
        $this->get(route('employees.edit', $foreign))->assertNotFound();
        $this->getJson(route('employees.numbers', $foreign))->assertNotFound();
        $this->post(route('employees.update', $foreign), $this->form())->assertNotFound();
        $this->patch(route('employees.status.update', $foreign), ['status' => 'suspended'])->assertNotFound();
        $this->delete(route('employees.destroy', $foreign))->assertNotFound();

        $this->assertSame('Hidden', $foreign->refresh()->first_name);
        $this->assertSame(EmployeeStatus::Active, $foreign->status);
    }

    public function test_paid_days_per_year_apply_to_everyone_without_their_own(): void
    {
        $usual = $this->employee(['basic_pay' => '26100.00']);
        $own = $this->employee(['basic_pay' => '26100.00', 'work_days_per_year' => '365']);

        $this->put(route('employees.work-days.update'), ['work_days_per_year' => '10'])->assertSessionHasErrors('work_days_per_year');
        $this->put(route('employees.work-days.update'), ['work_days_per_year' => '261'])->assertSessionHasNoErrors();

        $daily = fn (Employee $employee, string $rate) => $this->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->where('employee.rates.daily', $rate));
        $daily($usual, '1200.00');
        $daily($own, '858.08');
        $this->assertSame('313.0', $this->otherCompany->refresh()->work_days_per_year);
    }

    public function test_the_profile_shows_the_salary_grade_of_the_position(): void
    {
        [$department, $position] = $this->job();
        $position->update(['salary_grade_id' => SalaryGrade::factory()->create(['company_id' => $this->company->id])->id]);

        // Outside the 20,000 to 30,000 range: allowed, the pages only warn.
        $this->post(route('employees.store'), $this->form([
            'department_id' => $department->id, 'position_id' => $position->id, 'basic_pay' => '90000',
        ]))->assertSessionHasNoErrors();

        $this->get(route('employees.show', Employee::query()->sole()))
            ->assertInertia(fn (Assert $page) => $page->where('salaryGrade.max_monthly_pay', '30000.00'));
    }

    public function test_departments_and_positions_in_use_cannot_be_deleted(): void
    {
        [$department, $position] = $this->job();
        $employee = $this->employee(['department_id' => $department->id, 'position_id' => $position->id]);

        $this->delete(route('company.positions.destroy', $position));
        $this->assertModelExists($position);

        $employee->update(['position_id' => null]);
        $this->delete(route('company.positions.destroy', $position));
        $this->assertModelMissing($position);

        $this->delete(route('company.departments.destroy', $department));
        $this->assertModelExists($department);

        $employee->delete();
        $this->delete(route('company.departments.destroy', $department));
        $this->assertModelMissing($department);
    }

    public function test_deleting_a_company_removes_its_employees_and_photos(): void
    {
        Storage::fake('local');
        [$department, $position] = $this->job();
        $this->post(route('employees.store'), $this->form([
            'photo' => $this->photo('a.png'), 'department_id' => $department->id, 'position_id' => $position->id,
        ]));
        $path = (string) Employee::query()->sole()->photo_path;

        $this->company->delete();

        $this->assertSame(0, Employee::withTrashed()->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_new_employee_form_starts_with_the_usual_choices(): void
    {
        $this->travelTo('2026-12-26 20:00:00'); // Already the 27th in Manila.
        Department::factory()->create(['company_id' => $this->otherCompany->id]);

        $defaults = [
            'employee_number' => 'EMP-0001', 'date_hired' => '2026-12-27', 'department_id' => null, 'position_id' => null,
            'employment_status' => 'probationary', 'status' => 'active', 'salary_type' => 'monthly',
        ];
        $assertDefaults = fn (array $expected) => $this->get(route('employees.create'))
            ->assertInertia(fn (Assert $page) => $page->where('employee', null)->where('defaults', $expected)->where('companyWorkDays', '313.0'));

        $assertDefaults($defaults);

        // The only department is chosen already. With two, nobody can tell.
        [$department] = $this->job();
        $assertDefaults([...$defaults, 'department_id' => $department->id]);

        Department::factory()->create(['company_id' => $this->company->id]);
        $assertDefaults($defaults);

        $this->assertSame(0, Employee::query()->count(), 'Opening the form saves nothing.');
    }

    public function test_adding_another_employee_keeps_the_job_but_no_personal_details(): void
    {
        [$department, $position] = $this->job();
        $this->job('Sales', 'Agent');

        $response = $this->post(route('employees.store'), $this->form([
            'department_id' => $department->id, 'position_id' => $position->id, 'employment_status' => 'contractual',
            'salary_type' => 'daily', 'basic_pay' => '700', 'tin' => '012345678', 'add_another' => true,
        ]))->assertSessionHasNoErrors();

        $url = route('employees.create', [
            'department' => $department->id, 'position' => $position->id, 'employment' => 'contractual', 'salary' => 'daily',
        ]);
        $response->assertRedirect($url);

        $this->get($url)->assertDontSee('012345678')->assertInertia(fn (Assert $page) => $page
            ->where('employee', null)
            ->where('defaults.employee_number', 'EMP-0002')
            ->where('defaults.department_id', $department->id)
            ->where('defaults.position_id', $position->id)
            ->where('defaults.employment_status', 'contractual')
            ->where('defaults.salary_type', 'daily'));
    }

    public function test_form_defaults_ignore_choices_the_company_does_not_have(): void
    {
        $this->job();
        $this->job('Sales', 'Agent');
        $foreign = Position::factory()->create(['company_id' => $this->otherCompany->id]);

        $this->get(route('employees.create', [
            'department' => $foreign->department_id, 'position' => $foreign->id, 'employment' => 'boss', 'salary' => 'x',
        ]))->assertInertia(fn (Assert $page) => $page
            ->where('defaults.department_id', null)
            ->where('defaults.position_id', null)
            ->where('defaults.employment_status', 'probationary')
            ->where('defaults.salary_type', 'monthly'));
    }

    public function test_people_with_the_same_last_name_are_listed_by_first_name(): void
    {
        foreach (['Carla', 'Ana', 'Ben'] as $name) {
            $this->employee(['first_name' => $name, 'last_name' => 'Cruz']);
        }

        $this->get(route('employees.index'))->assertInertia(fn (Assert $page) => $page
            ->where('employees.data.0.name', 'Cruz, Ana')->where('employees.data.2.name', 'Cruz, Carla'));
        $this->get(route('employees.index', ['sort' => 'last_name', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page->where('employees.data.0.name', 'Cruz, Carla'));
    }
}
