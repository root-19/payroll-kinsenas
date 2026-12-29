<?php

namespace Tests\Feature\Portal;

use App\Models\Employee;
use App\Models\PortalInvitation;
use App\Models\User;
use App\Notifications\PortalInvite;
use App\Support\Portal\PortalAccess;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

class InvitationTest extends PortalTestCase
{
    private Employee $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->employee(['first_name' => 'Ana', 'email' => 'contact@example.com']);
    }

    public function test_the_owner_makes_a_link_and_the_employee_sets_a_password(): void
    {
        $response = $this->from(route('employees.show', $this->ana))->post(route('employees.portal.invite', $this->ana));
        $link = $response->assertRedirect(route('employees.show', $this->ana))->getSession()->get('inertia.flash_data.portalLink');
        $this->assertIsString($link);
        $token = basename($link);

        // Only the hash is stored, and the profile never shows the link.
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseHas('portal_invitations', ['employee_id' => $this->ana->id, 'token_hash' => hash('sha256', $token)]);
        $this->assertDatabaseMissing('portal_invitations', ['token_hash' => $token]);
        $this->get(route('employees.show', $this->ana));
        $this->get(route('employees.show', $this->ana))->assertDontSee($token)
            ->assertInertia(fn ($page) => $page->where('portal.state', 'invited')->where('portal.expires_on', '2026-06-08'));

        $this->signOut();
        $this->get($link)->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn ($page) => $page->component('auth/portal-invite')
                ->where('invitation.company', $this->company->name)->where('invitation.email', 'contact@example.com'));
        $this->accept($token, 'Ana.Login@Example.com')->assertRedirect(route('portal.dashboard'));

        $login = User::query()->where('email', 'ana.login@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($login);
        $this->assertTrue($login->isEmployee());
        $this->assertSame($this->company->id, $login->company_id);
        $this->assertSame($this->ana->id, $login->employee_id);
        $this->assertNull($login->plan);
        $this->assertNull($login->trial_started_at);
        $this->assertSame('contact@example.com', $this->ana->refresh()->email);
        $this->assertDatabaseCount('portal_invitations', 0);
        $this->assertDatabaseCount('companies', 2);
    }

    public function test_a_link_works_once(): void
    {
        $token = $this->token($this->ana);
        $this->signOut();
        $this->accept($token)->assertRedirect(route('portal.dashboard'));
        $this->signOut();

        $this->assertDoesNotWork($token);
        $this->assertSame(1, User::query()->where('employee_id', $this->ana->id)->count());
    }

    public function test_a_link_expires(): void
    {
        $token = $this->token($this->ana);
        $this->travel(PortalAccess::LINK_DAYS)->days();
        $this->travel(1)->minutes();

        $this->get(route('employees.show', $this->ana))->assertInertia(fn ($page) => $page->where('portal.state', 'expired'));
        $this->signOut();
        $this->assertDoesNotWork($token);
    }

    public function test_a_new_link_replaces_the_old_one_and_the_owner_can_cancel_it(): void
    {
        $old = $this->token($this->ana);
        $new = $this->token($this->ana);
        $this->assertDatabaseCount('portal_invitations', 1);
        $this->signOut();
        $this->assertDoesNotWork($old);
        $this->get(route('portal.invite.show', $new))->assertOk();

        $this->actingAs($this->user)->delete(route('employees.portal.revoke', $this->ana))->assertRedirect();
        $this->signOut();
        $this->assertDoesNotWork($new);
        $this->assertDoesNotWork('made-up');
    }

    public function test_someone_who_left_or_was_deleted_cannot_use_a_link(): void
    {
        $token = $this->token($this->ana);
        $this->ana->update(['status' => 'resigned', 'end_date' => '2026-05-31']);
        $this->signOut();
        $this->assertDoesNotWork($token);

        $this->actingAs($this->user)->post(route('employees.portal.invite', $this->ana))
            ->assertSessionMissing('inertia.flash_data.portalLink');
        $this->assertSame(hash('sha256', $token), PortalInvitation::query()->sole()->token_hash);

        $this->ana->update(['status' => 'active', 'end_date' => null]);
        $this->ana->delete();
        $this->signOut();
        $this->assertDoesNotWork($token);
        $this->assertDatabaseCount('portal_invitations', 0);
    }

    public function test_an_email_with_an_account_is_refused_without_saying_whose(): void
    {
        $token = $this->token($this->ana);
        $elsewhere = User::query()->findOrFail($this->otherCompany->owner_id);
        $this->signOut();

        foreach ([$this->user->email, strtoupper($elsewhere->email)] as $email) {
            $this->accept($token, $email)->assertSessionHasErrors(['email' => 'This email cannot be used here. Enter another one.']);
        }

        $this->assertGuest();
        $this->assertNull($elsewhere->refresh()->employee_id);
        $this->assertFalse($elsewhere->isEmployee());
        $this->assertDatabaseCount('portal_invitations', 1);
        $this->accept($token, 'free@example.com')->assertRedirect(route('portal.dashboard'));
    }

    public function test_the_role_and_company_cannot_be_sent_along(): void
    {
        $token = $this->token($this->ana);
        $this->signOut();
        $this->accept($token, 'ana@example.com', [
            'role' => 'owner', 'company_id' => $this->otherCompany->id, 'employee_id' => $this->employee()->id, 'plan' => 'professional',
        ])->assertRedirect(route('portal.dashboard'));

        $login = User::query()->where('email', 'ana@example.com')->sole();
        $this->assertTrue($login->isEmployee());
        $this->assertSame([$this->company->id, $this->ana->id], [$login->company_id, $login->employee_id]);
        $this->assertNull($login->plan);
    }

    public function test_weak_or_different_passwords_are_refused_and_the_link_stays_open(): void
    {
        $token = $this->token($this->ana);
        $this->signOut();
        $this->accept($token, 'ana@example.com', ['password_confirmation' => 'another'])->assertSessionHasErrors('password');
        $this->accept($token, 'ana@example.com', ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->accept($token, 'not an email')->assertSessionHasErrors('email');
        $this->assertDatabaseCount('portal_invitations', 1);
    }

    public function test_someone_signed_in_does_not_use_up_the_link(): void
    {
        $token = $this->token($this->ana);

        $this->get(route('portal.invite.show', $token))->assertOk()
            ->assertInertia(fn ($page) => $page->where('signedInAs', $this->user->email));
        $this->accept($token)->assertRedirect(route('portal.invite.show', $token));
        $this->assertDatabaseCount('portal_invitations', 1);
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_registering_never_joins_a_company(): void
    {
        $this->token($this->ana);
        $this->signOut();
        $this->post(route('register.store'), [
            'name' => 'Ana', 'email' => 'contact@example.com', 'password' => 'password', 'password_confirmation' => 'password',
            'company_id' => $this->company->id, 'employee_id' => $this->ana->id, 'role' => 'employee',
        ]);

        $user = User::query()->where('email', 'contact@example.com')->sole();
        $this->assertNull($user->company_id);
        $this->assertNull($user->employee_id);
        $this->assertFalse($user->isEmployee());
    }

    public function test_mail_is_offered_only_when_a_mailer_is_set_up(): void
    {
        Notification::fake();
        $this->get(route('employees.show', $this->ana))->assertInertia(fn ($page) => $page->where('portal.contact_email', null));
        $this->post(route('employees.portal.invite', $this->ana), ['email' => true])->assertSessionHas('inertia.flash_data.toast.type', 'error');
        Notification::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->get(route('employees.show', $this->ana))->assertInertia(fn ($page) => $page->where('portal.contact_email', 'contact@example.com'));
        $this->post(route('employees.portal.invite', $this->ana), ['email' => true])->assertSessionHas('inertia.flash_data.toast.type', 'success');
        Notification::assertSentOnDemand(PortalInvite::class, function (PortalInvite $invite, array $channels, AnonymousNotifiable $to): bool {
            $token = basename((string) $invite->toMail($to)->actionUrl);

            return $to->routes['mail'] === 'contact@example.com' && PortalAccess::find($token) !== null;
        });
    }

    public function test_another_company_cannot_touch_the_access(): void
    {
        $login = $this->login($this->ana);
        $this->actingAs(User::query()->findOrFail($this->otherCompany->owner_id));

        $this->post(route('employees.portal.invite', $this->ana))->assertNotFound();
        $this->delete(route('employees.portal.revoke', $this->ana))->assertNotFound();
        $this->patch(route('employees.portal.update', $this->ana), ['enabled' => false])->assertNotFound();
        $this->delete(route('employees.portal.destroy', $this->ana))->assertNotFound();
        $this->assertNull($login->refresh()->portal_disabled_at);
    }

    private function signOut(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->app['auth']->forgetGuards();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function accept(string $token, string $email = 'ana@example.com', array $changes = []): TestResponse
    {
        return $this->post(route('portal.invite.store', $token), [
            'email' => $email, 'password' => 'password', 'password_confirmation' => 'password', ...$changes,
        ]);
    }

    private function assertDoesNotWork(string $token): void
    {
        $users = User::query()->count();
        $this->get(route('portal.invite.show', $token))->assertNotFound()->assertInertia(fn ($page) => $page->where('invitation', null));
        $this->accept($token, 'late@example.com')->assertRedirect(route('portal.invite.show', $token));
        $this->assertGuest();
        $this->assertSame($users, User::query()->count());
    }
}
