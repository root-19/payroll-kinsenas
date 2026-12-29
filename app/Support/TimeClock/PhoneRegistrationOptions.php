<?php

namespace App\Support\TimeClock;

use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Webauthn\AuthenticatorSelectionCriteria;

/**
 * Asks for the fingerprint, face or PIN of the phone itself. A security key or
 * another phone will not do.
 */
class PhoneRegistrationOptions extends GenerateRegistrationOptions
{
    public function authenticatorSelection(): AuthenticatorSelectionCriteria
    {
        return AuthenticatorSelectionCriteria::create(
            authenticatorAttachment: AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_PLATFORM,
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
        );
    }

    /**
     * A passkey for signing in on this phone does not stand in the way.
     */
    public function excludedCredentials(PasskeyUser $user): array
    {
        return [];
    }
}
