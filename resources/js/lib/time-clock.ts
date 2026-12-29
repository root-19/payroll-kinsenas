/** Talks to the phone (fingerprint and location) and to the server. */

type Bytes = Uint8Array<ArrayBuffer>;

type DescriptorJson = { type: 'public-key'; id: string };

type CreationJson = Omit<
    PublicKeyCredentialCreationOptions,
    'challenge' | 'user' | 'excludeCredentials'
> & {
    challenge: string;
    user: { id: string; name: string; displayName: string };
};

type RequestJson = Omit<
    PublicKeyCredentialRequestOptions,
    'challenge' | 'allowCredentials'
> & { challenge: string; allowCredentials?: DescriptorJson[] };

export type Reading = {
    latitude: number;
    longitude: number;
    accuracy: number;
};

/** An answer the person can act on, shown as it is. */
export class ClockError extends Error {}

const LOCATION_TIMEOUT = 15_000;

const fromBase64Url = (value: string): Bytes =>
    Uint8Array.from(
        atob(value.replaceAll('-', '+').replaceAll('_', '/')),
        (character) => character.charCodeAt(0),
    );

const toBase64Url = (buffer: ArrayBuffer): string =>
    btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replaceAll('+', '-')
        .replaceAll('/', '_')
        .replaceAll('=', '');

const xsrfToken = (): string =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '',
    );

export const canUsePhone = (): boolean =>
    window.isSecureContext && 'PublicKeyCredential' in window;

/** Send JSON. A refusal becomes a ClockError with the reason. */
export async function send<T>(url: string, data: unknown): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify(data),
        });
    } catch {
        throw new ClockError(
            'There is no connection. Check your internet and try again.',
        );
    }

    if (response.ok) {
        return (await response.json()) as T;
    }

    if (response.status === 422) {
        const { errors } = (await response.json()) as {
            errors: Record<string, string[]>;
        };

        throw new ClockError(Object.values(errors)[0][0]);
    }

    throw new ClockError(
        {
            401: 'You were signed out. Reload the page and sign in again.',
            404: 'The time clock was turned off. Reload the page.',
            419: 'This page is too old. Reload it and try again.',
            429: 'Too many tries. Wait a minute, then try again.',
        }[response.status] ?? 'Something went wrong. Try again.',
    );
}

/** Ask for a fingerprint, face or PIN, and put refusals into words. */
async function ask<T>(prompt: () => Promise<Credential | null>): Promise<T> {
    try {
        const credential = await prompt();

        if (credential === null) {
            throw new ClockError('Your phone gave no answer. Try again.');
        }

        return credential as T;
    } catch (error) {
        if (error instanceof ClockError) {
            throw error;
        }

        throw new ClockError(
            error instanceof DOMException && error.name === 'NotAllowedError'
                ? 'The fingerprint check was cancelled or took too long. Try again.'
                : 'This phone could not do the fingerprint check. Set up a screen lock with a fingerprint, face or PIN, then try again.',
        );
    }
}

export async function createCredential(json: CreationJson): Promise<unknown> {
    const { rawId, id, type, response } = await ask<
        PublicKeyCredential & { response: AuthenticatorAttestationResponse }
    >(() =>
        navigator.credentials.create({
            publicKey: {
                ...json,
                challenge: fromBase64Url(json.challenge),
                user: { ...json.user, id: fromBase64Url(json.user.id) },
                excludeCredentials: [],
            },
        }),
    );

    return {
        id,
        rawId: toBase64Url(rawId),
        type,
        response: {
            clientDataJSON: toBase64Url(response.clientDataJSON),
            attestationObject: toBase64Url(response.attestationObject),
        },
    };
}

export async function signChallenge(json: RequestJson): Promise<unknown> {
    const { rawId, id, type, response } = await ask<
        PublicKeyCredential & { response: AuthenticatorAssertionResponse }
    >(() =>
        navigator.credentials.get({
            publicKey: {
                ...json,
                challenge: fromBase64Url(json.challenge),
                allowCredentials: (json.allowCredentials ?? []).map(
                    (credential) => ({
                        type: credential.type,
                        id: fromBase64Url(credential.id),
                    }),
                ),
            },
        }),
    );

    return {
        id,
        rawId: toBase64Url(rawId),
        type,
        response: {
            clientDataJSON: toBase64Url(response.clientDataJSON),
            authenticatorData: toBase64Url(response.authenticatorData),
            signature: toBase64Url(response.signature),
            userHandle: response.userHandle
                ? toBase64Url(response.userHandle)
                : null,
        },
    };
}

/** Read the location once. Null when it is refused or not available. */
export const readLocation = (): Promise<Reading | null> =>
    new Promise((resolve) => {
        if (!('geolocation' in navigator)) {
            resolve(null);

            return;
        }

        navigator.geolocation.getCurrentPosition(
            ({ coords: { latitude, longitude, accuracy } }) =>
                resolve({ latitude, longitude, accuracy }),
            () => resolve(null),
            {
                enableHighAccuracy: true,
                timeout: LOCATION_TIMEOUT,
                maximumAge: 0,
            },
        );
    });

/** True when reading the location shows no question from the browser. */
export const isLocationSettled = async (): Promise<boolean> => {
    try {
        const { state } = await navigator.permissions.query({
            name: 'geolocation',
        });

        return state !== 'prompt';
    } catch {
        return false;
    }
};

export type { CreationJson, RequestJson };
