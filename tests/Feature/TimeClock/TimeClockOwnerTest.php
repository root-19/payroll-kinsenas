<?php

namespace Tests\Feature\TimeClock;

use App\Models\ClockPunch;
use App\Models\TimeClockSetting;
use App\Models\User;
use App\Models\WorkSite;
use App\Support\TimeClock\OfficeNetwork;
use Illuminate\Support\Facades\Schema;

class TimeClockOwnerTest extends TimeClockTestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function settings(array $changes = []): array
    {
        return [
            'is_enabled' => true, 'outside_rule' => 'flag', 'networks' => [],
            'sites' => [['id' => null, 'name' => 'Main office', 'latitude' => 14.5995, 'longitude' => 120.9842, 'radius_m' => 150]],
            ...$changes,
        ];
    }

    public function test_the_page_starts_with_defaults_and_saves(): void
    {
        TimeClockSetting::query()->delete();
        WorkSite::query()->delete();
        $page = route('company.time-clock.edit');
        $save = route('company.time-clock.update');

        $this->actingAs($this->user)->get($page)->assertInertia(fn ($page) => $page->where('isSaved', false)
            ->where('settings.is_enabled', true)->where('settings.outside_rule', 'flag')->where('settings.sites.0.radius_m', 150));
        // Nothing counts until it is saved.
        $this->assertSame(0, TimeClockSetting::query()->count());

        $this->put($save, $this->settings(['sites' => [['name' => 'Main office', 'latitude' => null, 'longitude' => null, 'radius_m' => 150]]]))
            ->assertSessionHasErrors(['sites.0.latitude' => 'Choose the place on the map.']);
        $this->put($save, $this->settings(['sites' => []]))->assertSessionHasErrors('sites');
        $this->put($save, $this->settings(['networks' => ['0.0.0.0/0']]))->assertSessionHasErrors('networks.0');

        $this->put($save, $this->settings())->assertSessionHasNoErrors();
        $site = WorkSite::query()->sole();
        $this->put($save, $this->settings(['outside_rule' => 'block', 'sites' => [
            ['id' => $site->id, 'name' => 'Head office', 'latitude' => 14.6, 'longitude' => 121, 'radius_m' => '200'],
            ['name' => 'Warehouse', 'latitude' => 14.7, 'longitude' => 121, 'radius_m' => 300],
        ], 'networks' => ['203.0.113.7', '2001:db8:1:2::/64']]))->assertSessionHasNoErrors();

        $this->assertSame(['Head office', 'Warehouse'], WorkSite::query()->orderBy('id')->pluck('name')->all());
        $this->assertSame($site->id, WorkSite::query()->orderBy('id')->firstOrFail()->id);
        $this->get($page)->assertInertia(fn ($page) => $page->where('isSaved', true)->where('settings.outside_rule', 'block')
            ->has('settings.sites', 2)->has('settings.networks', 2)->where('network', ['value' => '127.0.0.1', 'isPublic' => false]));
        $this->put($save, $this->settings(['is_enabled' => false, 'sites' => []]))->assertSessionHasNoErrors();
        $this->assertSame(0, WorkSite::query()->count());
    }

    public function test_the_site_of_another_company_cannot_be_taken(): void
    {
        $this->turnOn($this->otherCompany);
        $theirs = WorkSite::query()->where('company_id', $this->otherCompany->id)->sole();

        $this->actingAs($this->user)->put(route('company.time-clock.update'), $this->settings(['sites' => [
            ['id' => $theirs->id, 'name' => 'Mine', 'latitude' => 1, 'longitude' => 1, 'radius_m' => 150],
        ]]))->assertSessionHasErrors('sites.0.id');
        $this->assertSame('Main office', $theirs->refresh()->name);
    }

    public function test_networks(): void
    {
        foreach (['203.0.113.7', '203.0.113.0/24', '2001:db8::1', '2001:db8:1:2::/64'] as $good) {
            $this->assertNull(OfficeNetwork::error($good), $good);
        }
        foreach (['', 'office', '203.0.113', '203.0.113.7/', '203.0.113.7/33', '203.0.113.7/-1', '10.0.0.0/8', '::/0', '1.1.1.1/24/8'] as $bad) {
            $this->assertNotNull(OfficeNetwork::error($bad), $bad);
        }
        $this->assertSame(['value' => '2001:db8:1:2::/64', 'isPublic' => false], OfficeNetwork::of('2001:db8:1:2:3:4:5:6'));
        $this->assertSame(['value' => '8.8.8.8', 'isPublic' => true], OfficeNetwork::of('8.8.8.8'));
    }

    public function test_the_log_filters_and_reviews(): void
    {
        $this->at('2026-12-14 07:50')->register($this->login, $this->phone);
        $this->at('2026-12-14 08:00')->punch('in');
        $this->at('2026-12-14 17:00')->punch('out', self::OUTSIDE);
        $page = fn (array $query = []) => $this->actingAs($this->user)->get(route('attendance.time-clock.index', $query))->assertOk();
        $total = fn (int $count) => fn ($page) => $page->where('punches.total', $count);

        $page()->assertInertia(fn ($page) => $page->where('punches.total', 2)->where('punches.data.0.is_flagged', true)
            ->where('punches.data.0.place', 'Outside the work sites')->has('employees', 1));
        $page(['show' => 'flagged'])->assertInertia($total(1));
        $page(['search' => 'reyes ana'])->assertInertia($total(2));
        $page(['search' => 'nobody'])->assertInertia($total(0));
        $page(['employee' => $this->ana->id])->assertInertia($total(2));
        $page(['employee' => 0])->assertInertia($total(0));
        $page(['from' => '2026-12-13', 'to' => '2026-12-13'])->assertInertia($total(0));
        $page(['from' => '2026-12-14', 'to' => '2026-12-14'])->assertInertia($total(2));

        $review = route('attendance.time-clock.review', $this->last()->id);
        $this->patch($review, ['reviewed' => true])->assertSessionHasNoErrors();
        $this->assertSame($this->user->id, $this->last()->reviewed_by);
        $page(['show' => 'review'])->assertInertia($total(0));
        $page(['show' => 'flagged'])->assertInertia($total(1));
        $this->patch($review, ['reviewed' => false]);
        $page(['show' => 'review'])->assertInertia($total(1));
        $this->assertSame(2, ClockPunch::query()->count());
    }

    public function test_the_employee_page_shows_the_phone(): void
    {
        $show = route('employees.show', $this->ana);
        $this->actingAs($this->user)->get($show)->assertInertia(fn ($page) => $page->where('timeClock', ['phone' => null, 'isOn' => true]));
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15)')->register($this->login, $this->phone);
        $this->actingAs($this->user)->get($show)->assertInertia(fn ($page) => $page->where('timeClock.phone.name', 'Android phone')->where('timeClock.phone.isUsable', true));
    }

    public function test_every_page_opens_before_the_migration(): void
    {
        (require database_path('migrations/2026_12_28_100000_create_time_clock_tables.php'))->down();
        $this->assertFalse(Schema::hasTable('clock_punches'));

        $this->actingAs($this->user);
        $this->get(route('company.time-clock.edit'))->assertOk()->assertInertia(fn ($page) => $page->where('isReady', false));
        $this->get(route('attendance.time-clock.index'))->assertOk()->assertInertia(fn ($page) => $page->where('isReady', false));
        $this->get(route('employees.show', $this->ana))->assertOk()->assertInertia(fn ($page) => $page->where('timeClock', null));
        $this->put(route('company.time-clock.update'), $this->settings())->assertNotFound();
        $this->patch(route('attendance.time-clock.review', 1), ['reviewed' => true])->assertNotFound();
        $this->delete(route('employees.portal.phone.destroy', $this->ana))->assertNotFound();

        $this->signIn($this->login)->get(route('portal.dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('timeClock', null));
        $this->postJson(route('portal.time-clock.options'), ['action' => 'in'])->assertNotFound();
        $this->postJson(route('portal.time-clock.phone.options'))->assertNotFound();

        // Removing a login and an employee still works too.
        $this->actingAs($this->user)->delete(route('employees.portal.destroy', $this->ana))->assertRedirect();
        $this->delete(route('employees.destroy', $this->ana))->assertRedirect();
        $this->assertSame(0, User::query()->where('employee_id', $this->ana->id)->count());
    }
}
