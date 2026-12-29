<?php

namespace App\Http\Controllers\Portal;

use App\Enums\OutsideRule;
use App\Enums\PunchAction;
use App\Enums\PunchPlace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PunchRequest;
use App\Models\ClockPhone;
use App\Models\Employee;
use App\Models\TimeClockSetting;
use App\Support\PayPeriods;
use App\Support\TimeClock\Challenge;
use App\Support\TimeClock\ClockPhones;
use App\Support\TimeClock\Location;
use App\Support\TimeClock\PunchClock;
use App\Support\TimeClock\TimeClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\VerifyPasskey;

/**
 * Time in and time out, signed by the employee's registered phone.
 */
class PunchController extends Controller
{
    use FindsPortalEmployee;

    /**
     * Answer with what the phone has to sign for one action.
     */
    public function options(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        [, $phone] = $this->ready($employee);
        $request->validate(['action' => ['required', Rule::enum(PunchAction::class)]]);
        $action = PunchAction::from($request->string('action')->toString());

        return response()->json(['options' => Challenge::issue($request->session(), $employee, $phone, $action)]);
    }

    public function store(PunchRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $employee = $this->employee($request);
        [$setting, $phone] = $this->ready($employee);
        $challenge = Challenge::take($request->session(), $employee) ?? throw self::refused(__('That took too long. Try again.'));
        $credential = $request->credential();

        // Other passkeys of the same person, such as one for signing in on a
        // computer, do not count.
        if ($verify->getPasskey($credential)->id !== $phone->passkey_id) {
            throw self::refused(__('This is not your registered phone. Ask your HR contact to remove the old one first.'));
        }

        $verify($credential, $challenge->options, $request->user());

        $location = Location::judge($setting, TimeClock::sites($employee->company), $request->reading(), $request->ip());

        if ($setting->outside_rule === OutsideRule::Block && ! $location->place->isInside()) {
            throw self::refused(self::blocked($location->place, $challenge->action));
        }

        try {
            ['punch' => $punch, 'isRepeat' => $isRepeat] = PunchClock::punch($employee, $challenge->action, $location, $request->ip(), $challenge->hash());
        } catch (UniqueConstraintViolationException) {
            throw self::refused(__('This was already recorded.'));
        }

        return response()->json([
            'action' => $punch->action->value,
            'time' => $punch->localTime()->format('H:i'),
            'isRepeat' => $isRepeat,
            'isOutside' => ! $punch->place->isInside(),
            'message' => $punch->note?->message(),
        ]);
    }

    /**
     * @return array{TimeClockSetting, ClockPhone}
     */
    private function ready(Employee $employee): array
    {
        $setting = TimeClock::active($employee->company) ?? abort(404);
        $phone = ClockPhones::of($employee);

        if ($phone?->passkey === null) {
            throw self::refused(__('Register your phone first.'));
        }

        if ($employee->date_hired->toDateString() > PayPeriods::today()->toDateString()) {
            throw self::refused(__('You can time in from your first day of work.'));
        }

        return [$setting, $phone];
    }

    private static function blocked(PunchPlace $place, PunchAction $action): string
    {
        $what = $action === PunchAction::In ? 'timed in' : 'timed out';

        return match ($place) {
            PunchPlace::NoLocation => "You were not {$what}. Your phone gave no location. Allow location for this site, or use the office Wi-Fi.",
            PunchPlace::Unclear => "You were not {$what}. Your phone’s location is not precise enough. Turn on GPS, step outside or near a window, and try again.",
            default => "You were not {$what}. You are not at a work site or on the office network.",
        };
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['punch' => $message]);
    }
}
