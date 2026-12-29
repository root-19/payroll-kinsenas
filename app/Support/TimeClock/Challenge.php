<?php

namespace App\Support\TimeClock;

use App\Enums\PunchAction;
use App\Models\ClockPhone;
use App\Models\Employee;
use Illuminate\Contracts\Session\Session;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * What the phone has to sign for one punch. It is kept in the session with the
 * employee and the action, so the punch itself cannot name another one.
 */
final readonly class Challenge
{
    private const string KEY = 'time-clock.punch';

    /** Enough to answer the questions of the phone. */
    private const int SECONDS = 120;

    private function __construct(
        public PunchAction $action,
        public PublicKeyCredentialRequestOptions $options,
    ) {}

    /**
     * Make a new one. An earlier one that was not used stops working.
     *
     * @return array<array-key, mixed> The options for the browser
     */
    public static function issue(Session $session, Employee $employee, ClockPhone $phone, PunchAction $action): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: Passkeys::relyingPartyId(),
            allowCredentials: [PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                Base64UrlSafe::decodeNoPadding((string) $phone->passkey?->credential_id),
            )],
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: Passkeys::timeout(),
        );

        $session->put(self::KEY, [
            'options' => WebAuthn::toJson($options),
            'employee' => $employee->id,
            'action' => $action->value,
            'expires' => now()->addSeconds(self::SECONDS)->getTimestamp(),
        ]);

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Take it out of the session. Null when there is none for this employee,
     * or when it took too long.
     */
    public static function take(Session $session, Employee $employee): ?self
    {
        $saved = $session->pull(self::KEY);

        if (! is_array($saved) || $saved['employee'] !== $employee->id || $saved['expires'] < now()->getTimestamp()) {
            return null;
        }

        return new self(
            PunchAction::from($saved['action']),
            WebAuthn::fromJson($saved['options'], PublicKeyCredentialRequestOptions::class),
        );
    }

    /**
     * Stored with the punch under a unique index, which also stops two
     * requests that read the same session at the same time.
     */
    public function hash(): string
    {
        return hash('sha256', $this->options->challenge);
    }
}
