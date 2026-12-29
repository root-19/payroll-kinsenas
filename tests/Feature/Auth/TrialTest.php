<?php

namespace Tests\Feature\Auth;

use App\Enums\Plan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class TrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function register(array $extra = []): User
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            ...$extra,
        ])->assertRedirect(route('dashboard', absolute: false));

        return User::query()->where('email', 'test@example.com')->sole();
    }

    private function trialUser(): User
    {
        $user = User::factory()->make()->startTrial(Plan::Professional);
        $user->save();

        return $user;
    }

    public function test_registration_starts_a_one_month_professional_trial()
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-27 04:00:00', 'UTC'));

        $user = $this->register();

        $this->assertSame(Plan::Professional, $user->plan);
        $this->assertSame('2026-12-27 04:00:00', $user->trial_started_at?->toDateTimeString());
        $this->assertSame('2027-01-27 04:00:00', $user->trial_ends_at?->toDateTimeString());
        $this->assertTrue($user->onTrial());
        $this->assertFalse($user->trialEnded());
        $this->assertSame(31, $user->trialDaysLeft());
    }

    public function test_a_trial_from_the_end_of_a_month_ends_on_the_last_day_of_the_next()
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 10:00:00', 'Asia/Manila'));

        $this->assertSame(
            '2027-02-28 10:00:00',
            $this->register()->trial_ends_at?->setTimezone('Asia/Manila')->toDateTimeString(),
        );
    }

    public function test_the_month_is_counted_on_the_philippine_calendar()
    {
        // Already 31 January in Manila, still 30 January in UTC.
        $this->travelTo(CarbonImmutable::parse('2027-01-31 02:00:00', 'Asia/Manila'));

        $this->assertSame('2027-02-27 18:00:00', $this->register()->trial_ends_at?->toDateTimeString());
    }

    public function test_plan_and_trial_values_from_the_client_are_ignored()
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-27 04:00:00', 'UTC'));

        $sent = [
            'plan' => 'enterprise',
            'trial_started_at' => '2020-01-01 00:00:00',
            'trial_ends_at' => '2099-01-01 00:00:00',
        ];

        $user = $this->register($sent);

        $this->patch(route('profile.update'), [
            'name' => 'New Name',
            'email' => $user->email,
            ...$sent,
        ])->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('New Name', $user->name);
        $this->assertSame(Plan::Professional, $user->plan);
        $this->assertSame('2026-12-27 04:00:00', $user->trial_started_at?->toDateTimeString());
        $this->assertSame('2027-01-27 04:00:00', $user->trial_ends_at?->toDateTimeString());
    }

    public function test_an_account_gets_only_one_trial()
    {
        $user = $this->trialUser();
        $endsAt = $user->trial_ends_at;

        $this->travel(2)->months();
        $user->startTrial(Plan::Professional)->save();

        $this->assertEquals($endsAt, $user->refresh()->trial_ends_at);
        $this->assertTrue($user->trialEnded());
    }

    public function test_the_dashboard_shows_the_days_left()
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-27 04:00:00', 'UTC'));
        $user = $this->trialUser();
        $this->travelTo(CarbonImmutable::parse('2027-01-26 05:00:00', 'UTC'));

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('trial', [
                    'plan' => 'Professional',
                    'active' => true,
                    'daysLeft' => 1,
                    'endsOn' => '27 January 2027',
                ])
                ->missing('auth.user.trial_ends_at')
                ->missing('auth.user.plan'),
        );
    }

    public function test_an_expired_trial_is_reported_without_locking_the_account()
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-27 04:00:00', 'UTC'));
        $user = $this->trialUser();
        $this->travelTo($user->trial_ends_at);

        $this->assertFalse($user->onTrial());
        $this->assertTrue($user->trialEnded());

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('trial.active', false)
                ->where('trial.daysLeft', 0)
                ->where('trial.endsOn', '27 January 2027'),
        );
    }

    public function test_an_existing_user_without_a_trial_keeps_working()
    {
        $user = User::factory()->create()->refresh();

        $this->assertNull($user->plan);
        $this->assertFalse($user->onTrial());
        $this->assertFalse($user->trialEnded());
        $this->assertSame(0, $user->trialDaysLeft());

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('trial', null),
        );
    }
}
