<?php

namespace Tests\Feature\Audit;

use App\Models\Employee;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Everything has to keep working between updating the code and running the
 * migration.
 */
class BeforeMigrationTest extends AuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::drop('audit_logs');
        $this->flushOnce();
    }

    public function test_pages_and_saves_work_without_the_table(): void
    {
        $this->post(route('logout'))->assertRedirect();
        $this->flushOnce();
        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'wrong']);
        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($this->user);

        $this->post(route('company.departments.store'), ['name' => 'Finance', 'is_active' => true])->assertSessionHasNoErrors();
        $this->post(route('employees.store'), $this->form())->assertSessionHasNoErrors();
        $employee = Employee::query()->sole();
        $this->post(route('employees.update', $employee), $this->form(['first_name' => 'Bea']))->assertSessionHasNoErrors();
        $this->getJson(route('employees.numbers', $employee))->assertOk();
        $this->get(route('employees.export'))->assertOk();
        $this->filed($employee, $this->type(attributes: ['balance_basis' => 'none']), '2026-06-08');
        $this->delete(route('employees.destroy', $employee))->assertRedirect(route('employees.index'));
        $this->assertSame('Finance', $this->company->departments()->sole()->name);

        foreach (['dashboard', 'employees.index', 'company.departments.index', 'attendance.daily.show', 'leave.requests.index', 'reports.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
    }

    public function test_the_page_says_that_nothing_is_logged_yet(): void
    {
        $this->get(route('audit-logs.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('audit-logs')->where('isReady', false)->where('logs.total', 0));
        $this->get(route('audit-logs.export'))->assertNotFound();
    }

    private function flushOnce(): void
    {
        Once::flush();
    }
}
