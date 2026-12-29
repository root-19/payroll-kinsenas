<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Support\Portal\PortalAccess;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessEndsTest extends PortalTestCase
{
    private Employee $ana;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->employee(['first_name' => 'Ana', 'date_hired' => '2024-01-08']);
        $this->login = $this->login($this->ana);
    }

    #[DataProvider('left')]
    public function test_leaving_ends_an_open_session(string $status): void
    {
        $this->signIn($this->login)->get(route('portal.dashboard'))->assertOk();

        $this->actingAs($this->user)->patch(route('employees.status.update', $this->ana), ['status' => $status, 'end_date' => '2026-06-01'])
            ->assertSessionHasNoErrors();

        $this->assertLockedOut();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function left(): array
    {
        return ['resigned' => ['resigned'], 'terminated' => ['terminated']];
    }

    public function test_someone_on_leave_keeps_access(): void
    {
        $this->ana->update(['status' => 'on_leave']);
        $this->signIn($this->login)->get(route('portal.dashboard'))->assertOk();
    }

    public function test_the_owner_turns_access_off_and_on(): void
    {
        $this->actingAs($this->user)->patch(route('employees.portal.update', $this->ana), ['enabled' => false]);
        $this->get(route('employees.show', $this->ana))->assertInertia(fn ($page) => $page->where('portal.state', 'disabled'));
        $this->assertLockedOut();

        // Signing in again does not help either.
        $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'password']);
        $this->get(route('portal.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->user)->patch(route('employees.portal.update', $this->ana), ['enabled' => true]);
        $this->app['auth']->guard('web')->logout();
        $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('portal.dashboard'));
        $this->get(route('portal.dashboard'))->assertOk();
    }

    public function test_removing_the_login_keeps_the_records_and_allows_a_new_invitation(): void
    {
        $this->signIn($this->login);
        $leave = $this->fileOwn();

        $this->actingAs($this->user)->delete(route('employees.portal.destroy', $this->ana))->assertRedirect();

        $this->assertModelMissing($this->login);
        $this->assertModelExists($this->ana);
        $this->assertDatabaseHas('leave_requests', ['id' => $leave, 'filed_by' => null]);
        $this->assertNotSame('', $this->token($this->ana));
    }

    public function test_deleting_the_employee_deletes_the_login(): void
    {
        $this->actingAs($this->user)->delete(route('employees.destroy', $this->ana))->assertRedirect(route('employees.index'));

        $this->assertModelMissing($this->login);
        $this->assertSoftDeleted($this->ana);
        $this->assertModelExists($this->company);
    }

    public function test_a_login_without_a_record_or_company_opens_nothing(): void
    {
        $this->login->forceFill(['employee_id' => null])->save();
        $this->assertLockedOut();

        $this->login->forceFill(['employee_id' => $this->ana->id, 'company_id' => $this->otherCompany->id])->save();
        $this->assertLockedOut();
    }

    public function test_an_employee_cannot_delete_their_account_or_the_company(): void
    {
        $this->signIn($this->login)->delete(route('profile.destroy'), ['password' => 'password'])->assertNotFound();

        $this->assertModelExists($this->login);
        $this->assertModelExists($this->company);
        $this->assertModelExists($this->ana);
    }

    public function test_an_owner_who_leaves_takes_the_company_and_its_logins_along(): void
    {
        $this->actingAs($this->user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->assertModelMissing($this->user);
        $this->assertModelMissing($this->company);
        $this->assertModelMissing($this->login);
        $this->assertModelExists($this->otherCompany);
    }

    public function test_the_audit_log_names_what_happened_without_secrets(): void
    {
        $before = (int) AuditLog::query()->max('id');
        $ben = $this->employee(['first_name' => 'Ben', 'last_name' => 'Cruz', 'middle_name' => null, 'suffix' => null]);
        $token = $this->actingAs($this->user)->token($ben);
        PortalAccess::revoke($ben);
        PortalAccess::revoke($ben);
        $token2 = $this->token($ben);
        PortalAccess::accept($token2, 'ben@example.com', 'secret-password');
        PortalAccess::setEnabled($ben, true);
        PortalAccess::setEnabled($ben, false);
        PortalAccess::setEnabled($ben, true);
        PortalAccess::removeLogin($ben);
        PortalAccess::removeLogin($ben);
        $this->signIn($this->login)->put(route('portal.profile.email'), ['login_email' => 'new.address@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();

        $entries = AuditLog::query()->where('id', '>', $before)->where('module', 'portal')->orderBy('id')->get();
        $this->assertSame([
            'Made a portal invitation for Ben Cruz.', 'Cancelled the portal invitation for Ben Cruz.', 'Made a portal invitation for Ben Cruz.',
            'Set up the portal login of Ben Cruz from an invitation.', 'Turned portal access off for Ben Cruz.',
            'Turned portal access on for Ben Cruz.', 'Removed the portal login of Ben Cruz.', 'Changed their sign-in email.',
        ], $entries->pluck('description')->all());

        foreach ([$token, $token2, 'ben@example.com', 'new.address@example.com', 'secret-password'] as $secret) {
            $this->assertStringNotContainsString($secret, AuditLog::query()->get()->toJson());
        }
    }

    private function assertLockedOut(): void
    {
        foreach (['portal.dashboard', 'appearance.edit'] as $name) {
            $this->signIn($this->login)->get(route($name))->assertRedirect(route('login'))->assertSessionHas('status');
            $this->assertGuest();
        }

        $this->signIn($this->login)->getJson(route('portal.leave.preview'))->assertUnauthorized();
        $this->assertGuest();
    }

    private function fileOwn(): int
    {
        $this->post(route('portal.leave.store'), [
            'leave_type_id' => $this->type()->id, 'start_date' => '2026-06-10', 'end_date' => '2026-06-10',
        ])->assertSessionHasNoErrors();

        return (int) $this->ana->leaveRequests()->sole()->id;
    }
}
