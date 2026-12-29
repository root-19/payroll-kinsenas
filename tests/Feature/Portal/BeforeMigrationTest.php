<?php

namespace Tests\Feature\Portal;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The owner's app has to keep working between updating the code and running
 * the portal migrations.
 */
class BeforeMigrationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['800001_create_portal_invitations_table', '800000_add_portal_columns_to_users_table'] as $migration) {
            (require database_path("migrations/2026_12_27_{$migration}.php"))->down();
        }

        $this->user = User::factory()->create();
        $this->company = Company::factory()->ownedBy($this->user)->create();
    }

    public function test_the_columns_and_table_are_really_missing(): void
    {
        $this->assertFalse(Schema::hasTable('portal_invitations'));
        $this->assertSame([], array_intersect(['role', 'employee_id', 'portal_disabled_at'], Schema::getColumnListing('users')));
    }

    public function test_the_owner_can_sign_in_and_open_every_page(): void
    {
        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);

        $employee = Employee::factory()->create(['company_id' => $this->company->id]);

        foreach ([
            route('dashboard'), route('company.profile.edit'), route('company.departments.index'),
            route('employees.index'), route('employees.create'), route('employees.show', $employee), route('employees.edit', $employee),
            route('attendance.daily.show'), route('attendance.reports.index'), route('attendance.reports.show', $employee),
            route('leave.requests.index'), route('leave.requests.create'), route('leave.balances.index'),
            route('profile.edit'), route('appearance.edit'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('employees.show', $employee))->assertInertia(fn ($page) => $page->where('portal', null));
    }

    public function test_accounts_and_records_can_be_added_and_deleted(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New Owner', 'email' => 'new@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);

        $this->actingAs($this->user);
        $employee = Employee::factory()->create(['company_id' => $this->company->id]);
        $this->patch(route('employees.status.update', $employee), ['status' => 'suspended'])->assertSessionHasNoErrors();
        $this->delete(route('employees.destroy', $employee))->assertRedirect(route('employees.index'));
        $this->assertSoftDeleted($employee);

        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        $this->assertModelMissing($this->user);
        $this->assertModelMissing($this->company);
    }

    public function test_the_portal_is_closed(): void
    {
        $employee = Employee::factory()->create(['company_id' => $this->company->id]);

        $this->post(route('portal.invite.store', 'token'), ['email' => 'a@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect(route('portal.invite.show', 'token'));

        $this->actingAs($this->user);
        $this->get(route('portal.dashboard'))->assertForbidden();
        $this->post(route('employees.portal.invite', $employee))->assertNotFound();
        $this->delete(route('employees.portal.revoke', $employee))->assertNotFound();
        $this->patch(route('employees.portal.update', $employee), ['enabled' => false])->assertNotFound();
        $this->delete(route('employees.portal.destroy', $employee))->assertNotFound();
    }
}
