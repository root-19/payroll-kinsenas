<?php

namespace Tests\Feature\TimeClock;

use App\Enums\OutsideRule;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ClockPhone;
use App\Models\ClockPunch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\TimeClockSetting;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Passkey;
use LogicException;

class PunchSecurityTest extends TimeClockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->at('2026-12-14 07:55')->register($this->login, $this->phone);
    }

    public function test_registering_needs_the_password_and_the_agreement(): void
    {
        $ben = $this->loginOf($this->onShift(['first_name' => 'Ben']), 'ben@example.com');
        $url = route('portal.time-clock.phone.options');

        $this->signIn($ben)->postJson($url, ['agreed' => true, 'password' => 'wrong'])->assertJsonValidationErrors('password');
        $this->postJson($url, ['agreed' => false, 'password' => 'password'])->assertJsonValidationErrors('agreed');
        $this->postJson(route('portal.time-clock.phone.store'), ['credential' => $this->phone->register(['user' => ['id' => 'AA'], 'challenge' => 'AA'])])
            ->assertJsonValidationErrors('credential');
        $this->assertSame(1, ClockPhone::query()->count());
        $this->assertSame('2026-12-13 23:55:00', ClockPhone::query()->sole()->agreed_at->toDateTimeString());
    }

    public function test_a_second_phone_needs_the_owner(): void
    {
        $this->signIn($this->login)->postJson(route('portal.time-clock.phone.options'), ['agreed' => true, 'password' => 'password'])
            ->assertJsonValidationErrors('credential');

        // Deleting the passkey does not clear the way either.
        Passkey::query()->sole()->delete();
        $this->postJson(route('portal.time-clock.phone.options'), ['agreed' => true, 'password' => 'password'])->assertJsonValidationErrors('credential');
        $this->postJson(route('portal.time-clock.options'), ['action' => 'in'])->assertJsonValidationErrors('punch');

        $this->actingAs($this->user)->delete(route('employees.portal.phone.destroy', $this->ana))->assertRedirect();
        $this->phone = new SoftPhone;
        $this->register($this->login, $this->phone);
        $this->punch('in')->assertOk();
    }

    public function test_registering_without_a_fingerprint_check_is_refused(): void
    {
        $ben = $this->loginOf($this->onShift(['first_name' => 'Ben']), 'ben@example.com');
        $phone = new SoftPhone;
        $phone->checksFingerprint = false;
        $options = $this->signIn($ben)->postJson(route('portal.time-clock.phone.options'), ['agreed' => true, 'password' => 'password'])->json('options');
        $this->assertSame('platform', $options['authenticatorSelection']['authenticatorAttachment']);

        $this->postJson(route('portal.time-clock.phone.store'), ['credential' => $phone->register($options)])->assertUnprocessable();
        $this->assertSame(1, Passkey::query()->count());
    }

    public function test_a_signed_punch_is_recorded_with_the_servers_time(): void
    {
        $credential = $this->phone->sign($this->challenge('in'));
        $this->postJson(route('portal.time-clock.store'), [
            'credential' => $credential, 'location' => self::INSIDE,
            // None of these are read.
            'action' => 'out', 'time' => '06:00', 'punched_at' => '2026-12-14 06:00', 'inside' => true, 'employee_id' => 999,
        ])->assertOk()->assertJson(['action' => 'in', 'time' => '07:55', 'isOutside' => false]);

        $punch = $this->last();
        $this->assertSame([$this->ana->id, 'in', 'site', false, 'Main office'], [$punch->employee_id, $punch->action->value, $punch->place->value, $punch->is_flagged, $punch->site_name]);
        $this->assertEqualsWithDelta(16, $punch->distance_m, 2);
        $this->assertSame(['07:55', null], $this->times('2026-12-14'));
    }

    public function test_a_signature_works_once(): void
    {
        $body = ['credential' => $this->phone->sign($this->challenge('in')), 'location' => self::INSIDE];
        $this->postJson(route('portal.time-clock.store'), $body)->assertOk();
        $this->at('2026-12-14 17:00');
        $this->postJson(route('portal.time-clock.store'), $body)->assertUnprocessable();

        // Not against a new challenge either.
        $this->challenge('out');
        $this->postJson(route('portal.time-clock.store'), $body)->assertUnprocessable();
        $this->assertSame(1, ClockPunch::query()->count());
    }

    public function test_the_database_refuses_the_same_challenge_twice(): void
    {
        $credential = $this->phone->sign($this->challenge('in'));
        $saved = session('time-clock.punch');
        $this->postJson(route('portal.time-clock.store'), ['credential' => $credential])->assertOk();

        // As if two requests had read the session at the same moment.
        $this->at('2026-12-14 08:10')->withSession(['time-clock.punch' => [...$saved, 'expires' => now()->addMinute()->getTimestamp()]]);
        $this->postJson(route('portal.time-clock.store'), ['credential' => $this->phone->sign(
            ['challenge' => json_decode($saved['options'], true)['challenge']],
        )])->assertJsonValidationErrors(['punch' => 'already recorded']);
        $this->assertSame(1, ClockPunch::query()->count());
    }

    public function test_a_challenge_runs_out(): void
    {
        $credential = $this->phone->sign($this->challenge('in'));
        $this->at('2026-12-14 07:58');
        $this->postJson(route('portal.time-clock.store'), ['credential' => $credential])->assertJsonValidationErrors(['punch' => 'too long']);
    }

    public function test_forged_signatures_are_refused(): void
    {
        $wrongKey = $this->phone->forgery();
        $this->postJson(route('portal.time-clock.store'), ['credential' => $wrongKey->sign($this->challenge('in'))])->assertUnprocessable();

        $this->phone->checksFingerprint = false;
        $this->punch('in')->assertUnprocessable();
        $this->phone->checksFingerprint = true;

        $this->phone->origin = 'https://evil.example';
        $this->punch('in')->assertUnprocessable();
        $this->phone->origin = 'http://localhost';

        $options = $this->challenge('in');
        $this->postJson(route('portal.time-clock.store'), ['credential' => $this->phone->sign([...$options, 'challenge' => 'AAAA'])])->assertUnprocessable();
        $this->challenge('in');
        $this->postJson(route('portal.time-clock.store'), ['credential' => ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => ['a' => 1]]])
            ->assertUnprocessable();

        $this->assertSame(0, ClockPunch::query()->count());
        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_the_phone_of_another_employee_is_refused(): void
    {
        $ben = $this->onShift(['first_name' => 'Ben']);
        $benPhone = new SoftPhone;
        $this->register($this->loginOf($ben, 'ben@example.com'), $benPhone);

        $this->postJson(route('portal.time-clock.store'), ['credential' => $benPhone->sign($this->challenge('in'))])->assertUnprocessable();

        // A challenge of one employee is not for another.
        $options = $this->challenge('in');
        $this->signIn(User::query()->where('employee_id', $ben->id)->sole())
            ->postJson(route('portal.time-clock.store'), ['credential' => $benPhone->sign($options)])->assertUnprocessable();
        $this->assertSame(0, ClockPunch::query()->count());
    }

    public function test_another_passkey_of_the_same_employee_is_refused(): void
    {
        $laptop = new SoftPhone;
        $this->signIn($this->login)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $options = $this->getJson(route('passkey.registration-options'))->assertOk()->json('options');
        $this->postJson(route('passkey.store'), ['name' => 'Laptop', 'credential' => $laptop->register($options)])->assertSuccessful();
        $this->assertSame(2, $this->login->passkeys()->count());

        $this->postJson(route('portal.time-clock.store'), ['credential' => $laptop->sign($this->challenge('in'))])
            ->assertJsonValidationErrors(['punch' => 'not your registered phone']);
    }

    public function test_a_login_that_was_turned_off_gets_in_with_no_passkey(): void
    {
        $login = function (): TestResponse {
            $this->app['auth']->guard('web')->logout();
            $options = $this->getJson(route('passkey.login-options'))->assertOk()->json('options');

            return $this->postJson(route('passkey.login'), ['credential' => $this->phone->sign($options)]);
        };
        $login()->assertSuccessful();
        $this->assertAuthenticatedAs($this->login);

        $this->login->forceFill(['portal_disabled_at' => now()])->save();
        $login()->assertUnprocessable();
        $this->assertGuest();

        $this->signIn($this->login)->postJson(route('portal.time-clock.options'), ['action' => 'in'])->assertUnauthorized();
    }

    public function test_nothing_works_while_the_clock_is_off(): void
    {
        $credential = $this->phone->sign($this->challenge('in'));
        TimeClockSetting::query()->update(['is_enabled' => false]);

        $this->postJson(route('portal.time-clock.store'), ['credential' => $credential])->assertNotFound();
        $this->postJson(route('portal.time-clock.options'), ['action' => 'in'])->assertNotFound();
        $this->get(route('portal.dashboard'))->assertInertia(fn ($page) => $page->where('timeClock', null));
    }

    public function test_outside_and_missing_locations_are_flagged(): void
    {
        $cases = [
            [self::OUTSIDE, 'outside'], [null, 'no_location'], [[...self::INSIDE, 'accuracy' => 3000], 'unclear'],
            // 151 m north of the centre is just past the edge.
            [['latitude' => 14.5995 + 151 / 111195, 'longitude' => 120.9842, 'accuracy' => 5], 'outside'],
            [['latitude' => 14.5995 + 149 / 111195, 'longitude' => 120.9842, 'accuracy' => 5], 'site'],
        ];

        foreach ($cases as $index => [$location, $place]) {
            $this->at('2026-12-14 08:'.(10 + $index * 5));
            $this->punch($index % 2 ? 'out' : 'in', $location)->assertOk()->assertJson(['isOutside' => $place !== 'site']);
            $this->assertSame([$place, $place !== 'site'], [$this->last()->place->value, ! $this->last()->place->isInside()]);
        }

        $this->postJson(route('portal.time-clock.store'), ['credential' => $this->phone->sign($this->challenge('in')), 'location' => ['latitude' => 200, 'longitude' => 1, 'accuracy' => 1]])
            ->assertJsonValidationErrors('location.latitude');
    }

    public function test_the_block_rule_records_nothing_outside(): void
    {
        $this->turnOn($this->company, OutsideRule::Block);

        foreach ([self::OUTSIDE, null, [...self::INSIDE, 'accuracy' => 3000]] as $location) {
            $this->punch('in', $location)->assertJsonValidationErrors(['punch' => 'You were not timed in']);
        }
        $this->assertSame(0, ClockPunch::query()->count() + AttendanceRecord::query()->count());

        $this->punch('in')->assertOk();
    }

    public function test_the_office_network_is_enough(): void
    {
        $this->turnOn($this->company, OutsideRule::Block);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);

        $this->punch('in', null)->assertOk()->assertJson(['isOutside' => false]);
        $this->assertSame(['network', false, '203.0.113.7'], [$this->last()->place->value, $this->last()->is_flagged, $this->last()->ip_address]);

        $this->at('2026-12-14 17:00')->withServerVariables(['REMOTE_ADDR' => '203.0.113.8']);
        $this->punch('out', null)->assertUnprocessable();
    }

    public function test_the_sites_of_another_company_do_not_count(): void
    {
        $this->turnOn($this->otherCompany);
        WorkSite::query()->where('company_id', $this->company->id)->update(['latitude' => 7.07, 'longitude' => 125.6]);
        $this->punch('in')->assertOk()->assertJson(['isOutside' => true]);
    }

    public function test_punches_cannot_be_changed_or_deleted(): void
    {
        $this->punch('in');
        $punch = $this->last();

        try {
            $punch->update(['work_date' => '2026-12-01']);
            $this->fail('The punch was changed.');
        } catch (LogicException) {
            $this->assertSame('2026-12-14', $punch->refresh()->work_date);
        }
        $this->expectException(LogicException::class);
        $punch->delete();
    }

    public function test_the_log_names_no_place(): void
    {
        $this->punch('in', self::OUTSIDE);
        $this->actingAs($this->user)->patch(route('attendance.time-clock.review', $this->last()->id), ['reviewed' => true]);
        $this->delete(route('employees.portal.phone.destroy', $this->ana));

        $text = AuditLog::query()->get()->toJson();
        $this->assertStringContainsString('Registered a phone', $text);
        $this->assertStringContainsString('Reviewed the time in of', $text);
        $this->assertStringContainsString('Removed the time clock phone', $text);
        $this->assertStringNotContainsString('14.67', $text);
        $this->assertStringNotContainsString('121.04', $text);
    }

    public function test_another_owner_sees_and_changes_nothing(): void
    {
        $this->punch('in', self::OUTSIDE);
        $punch = $this->last()->id;
        $stranger = User::query()->findOrFail(Company::query()->findOrFail($this->otherCompany->id)->owner_id);

        $this->actingAs($stranger)->patch(route('attendance.time-clock.review', $punch), ['reviewed' => true])->assertNotFound();
        $this->delete(route('employees.portal.phone.destroy', $this->ana))->assertNotFound();
        $this->get(route('attendance.time-clock.index', ['employee' => $this->ana->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('punches.total', 0)->where('employees', []));
        $this->assertNull($this->last()->reviewed_at);
        $this->assertSame(1, ClockPhone::query()->count());
    }

    public function test_deleting_the_employee_or_login_takes_the_phone_with_it(): void
    {
        $this->punch('in');
        $this->actingAs($this->user)->delete(route('employees.portal.destroy', $this->ana));
        $this->assertSame([0, 0, 1], [ClockPhone::query()->count(), Passkey::query()->count(), ClockPunch::query()->count()]);

        Employee::query()->findOrFail($this->ana->id)->delete();
        $this->get(route('attendance.time-clock.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('punches.data.0.name', $this->ana->listName())->where('punches.data.0.employee_id', null)->has('employees', 1));
    }
}
