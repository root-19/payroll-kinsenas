<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CredentialRequest;
use App\Support\TimeClock\ClockPhones;
use App\Support\TimeClock\PhoneRegistrationOptions;
use App\Support\TimeClock\TimeClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialCreationOptions;

/**
 * Registers the phone an employee times in with.
 */
class ClockPhoneController extends Controller
{
    use FindsPortalEmployee;

    private const string KEY = 'time-clock.phone';

    /** Time to answer the questions of the phone, in seconds. */
    private const int SECONDS = 300;

    /**
     * Take the password and the agreement, and answer with what the phone has
     * to sign.
     */
    public function options(Request $request, PhoneRegistrationOptions $generate): JsonResponse
    {
        $employee = $this->employee($request);
        abort_if(TimeClock::active($employee->company) === null, 404);
        $request->validate([
            'agreed' => ['accepted'],
            'password' => ['required', 'string', 'current_password'],
        ], [
            'agreed.accepted' => __('Tick the box if you agree.'),
            'password.current_password' => __('This is not your portal password.'),
        ]);

        if (ClockPhones::of($employee) !== null) {
            throw self::alreadyRegistered();
        }

        $options = $generate($request->user());
        $request->session()->put(self::KEY, [
            'options' => WebAuthn::toJson($options),
            'user' => $request->user()->id,
            'agreed_at' => now()->getTimestamp(),
        ]);

        return response()->json(['options' => WebAuthn::toBrowserArray($options)]);
    }

    public function store(CredentialRequest $request, StorePasskey $store): JsonResponse
    {
        $employee = $this->employee($request);
        abort_if(TimeClock::active($employee->company) === null, 404);
        $user = $request->user();
        $saved = $request->session()->pull(self::KEY);

        if (! is_array($saved) || $saved['user'] !== $user->id || $saved['agreed_at'] < now()->getTimestamp() - self::SECONDS) {
            throw ValidationException::withMessages(['credential' => __('That took too long. Try again.')]);
        }

        $credential = $request->credential();
        $name = ClockPhones::nameFrom($request->userAgent());
        $phone = ClockPhones::register(
            $employee, $user, $name, Carbon::createFromTimestamp($saved['agreed_at']),
            fn () => $store($user, "Time clock ({$name})", $credential, WebAuthn::fromJson($saved['options'], PublicKeyCredentialCreationOptions::class)),
        );

        return $phone === null ? throw self::alreadyRegistered() : response()->json(['name' => $phone->name]);
    }

    private static function alreadyRegistered(): ValidationException
    {
        return ValidationException::withMessages([
            'credential' => __('You already have a registered phone. Ask your HR contact to remove it first.'),
        ]);
    }
}
