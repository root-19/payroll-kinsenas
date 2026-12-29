<?php

namespace Tests\Feature\TimeClock;

use App\Enums\OutsideRule;
use App\Models\ClockPunch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\TimeClockSetting;
use App\Models\User;
use App\Models\WorkSite;
use App\Support\Portal\PortalAccess;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Attendance\AttendanceTestCase;

abstract class TimeClockTestCase extends AttendanceTestCase
{
    protected const array INSIDE = ['latitude' => 14.5996, 'longitude' => 120.9843, 'accuracy' => 12];

    protected const array OUTSIDE = ['latitude' => 14.6760, 'longitude' => 121.0437, 'accuracy' => 12];

    protected Employee $ana;

    protected User $login;

    protected SoftPhone $phone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        // The address of this computer is in .env and differs per developer.
        config(['passkeys.relying_party_id' => 'localhost', 'passkeys.allowed_origins' => ['http://localhost']]);
        $this->turnOn($this->company);
        $this->ana = $this->onShift(['first_name' => 'Ana', 'last_name' => 'Reyes', 'date_hired' => '2024-01-08']);
        $this->login = $this->loginOf($this->ana, 'ana@example.com');
        $this->phone = new SoftPhone;
    }

    protected function turnOn(Company $company, OutsideRule $rule = OutsideRule::Flag): void
    {
        $setting = TimeClockSetting::query()->firstOrNew(['company_id' => $company->id]);
        $setting->forceFill([
            'company_id' => $company->id, 'is_enabled' => true, 'outside_rule' => $rule, 'networks' => ['203.0.113.7'],
        ])->save();

        if (WorkSite::query()->where('company_id', $company->id)->doesntExist()) {
            (new WorkSite)->forceFill([
                'company_id' => $company->id, 'name' => 'Main office', 'latitude' => 14.5995, 'longitude' => 120.9842, 'radius_m' => 150,
            ])->save();
        }
    }

    protected function loginOf(Employee $employee, string $email): User
    {
        $login = PortalAccess::accept(basename((string) PortalAccess::invite($employee, $this->user)), $email, 'password');
        $this->assertNotNull($login);

        return User::query()->findOrFail($login->id);
    }

    /**
     * Go to a moment in Manila.
     */
    protected function at(string $time): static
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Manila'));

        return $this;
    }

    protected function signIn(User $login): static
    {
        return $this->actingAs(User::query()->findOrFail($login->id));
    }

    protected function register(User $login, SoftPhone $phone): static
    {
        $options = $this->signIn($login)->postJson(route('portal.time-clock.phone.options'), ['agreed' => true, 'password' => 'password'])
            ->assertOk()->json('options');
        $this->postJson(route('portal.time-clock.phone.store'), ['credential' => $phone->register($options)])->assertOk();

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function challenge(string $action): array
    {
        return $this->signIn($this->login)->postJson(route('portal.time-clock.options'), ['action' => $action])->assertOk()->json('options');
    }

    /**
     * @param  array<string, mixed>|null  $location
     * @return TestResponse<Response>
     */
    protected function punch(string $action, ?array $location = self::INSIDE): TestResponse
    {
        return $this->postJson(route('portal.time-clock.store'), [
            'credential' => $this->phone->sign($this->challenge($action)), 'location' => $location,
        ]);
    }

    protected function last(): ClockPunch
    {
        return ClockPunch::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array{string|null, string|null}
     */
    protected function times(string $date): array
    {
        $record = $this->recordOf($this->ana, $date);

        return [$record->time_in, $record->time_out];
    }
}
