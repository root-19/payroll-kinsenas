import { router } from '@inertiajs/react';
import { Fingerprint } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import { Card } from '@/components/dashboard/card';
import { CheckboxField, Field } from '@/components/data/field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatShortDate, formatTime } from '@/lib/dates';
import type { CreationJson, RequestJson } from '@/lib/time-clock';
import {
    canUsePhone,
    createCredential,
    isLocationSettled,
    readLocation,
    send,
    signChallenge,
} from '@/lib/time-clock';
import { options, store } from '@/routes/portal/time-clock';
import {
    options as phoneOptions,
    store as storePhone,
} from '@/routes/portal/time-clock/phone';

type Action = 'in' | 'out';

export type TimeClockState = {
    phone: { name: string; isUsable: boolean } | null;
    blocksOutside: boolean;
    company: string;
    next: Action;
    last: { action: Action; date: string; time: string } | null;
};

type Result = {
    action: Action;
    time: string;
    isRepeat: boolean;
    isOutside: boolean;
    message: string | null;
};

const LABELS: Record<Action, string> = { in: 'Time in', out: 'Time out' };
const DONE: Record<Action, string> = { in: 'Timed in', out: 'Timed out' };

const muted = 'text-sm text-muted-foreground';

const reload = () => router.reload({ only: ['timeClock', 'attendance'] });

const messageOf = (error: unknown): string =>
    error instanceof Error ? error.message : 'Something went wrong. Try again.';

export function TimeClock({
    clock,
    today,
}: {
    clock: TimeClockState;
    today: string;
}) {
    // The server cannot know this, so it starts as usable.
    const isSupported = useSyncExternalStore(
        () => () => {},
        canUsePhone,
        () => true,
    );

    return (
        <Card title="Time clock">
            <div className="mt-3">
                {!isSupported ? (
                    <p className={muted}>
                        This browser cannot check your fingerprint. Open the
                        portal in Chrome or Safari on your phone, with an
                        address that starts with https.
                    </p>
                ) : clock.phone === null ? (
                    <RegisterPhone company={clock.company} />
                ) : clock.phone.isUsable ? (
                    <Punch clock={clock} today={today} />
                ) : (
                    <p className={muted}>
                        The passkey of your registered phone was deleted, so you
                        cannot time in. Ask your HR contact to remove the phone,
                        then register it again here.
                    </p>
                )}
            </div>
        </Card>
    );
}

function Punch({ clock, today }: { clock: TimeClockState; today: string }) {
    const [busy, setBusy] = useState<Action | null>(null);
    const [result, setResult] = useState<Result>();
    const [error, setError] = useState<string>();
    const { next, last, blocksOutside } = clock;
    const other: Action = next === 'in' ? 'out' : 'in';

    const punch = async (action: Action) => {
        setBusy(action);
        setError(undefined);
        setResult(undefined);

        try {
            const reading = readLocation();

            // One question at a time: the browser may still ask for location.
            if (!(await isLocationSettled())) {
                await reading;
            }

            const { options: json } = await send<{ options: RequestJson }>(
                options.url(),
                { action },
            );
            const credential = await signChallenge(json);

            setResult(
                await send<Result>(store.url(), {
                    credential,
                    location: await reading,
                }),
            );
            reload();
        } catch (failure) {
            setError(messageOf(failure));
        } finally {
            setBusy(null);
        }
    };

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-4">
                <div className="flex flex-wrap items-center gap-2 max-sm:w-full">
                    <Button
                        type="button"
                        size="lg"
                        className="h-12 px-7 text-base max-sm:w-full"
                        disabled={busy !== null}
                        onClick={() => void punch(next)}
                    >
                        {busy === next ? <Spinner /> : <Fingerprint />}
                        {LABELS[next]}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        className="max-sm:w-full"
                        disabled={busy !== null}
                        onClick={() => void punch(other)}
                    >
                        {busy === other && <Spinner />}
                        {LABELS[other]} instead
                    </Button>
                </div>
                <p className={muted}>
                    {last
                        ? `Last: ${LABELS[last.action].toLowerCase()} at ${formatTime(last.time)}${last.date === today ? ' today' : ` on ${formatShortDate(last.date)}`}.`
                        : 'You have not timed in yet.'}
                    {blocksOutside &&
                        ' This works at a work site or on the office network only.'}
                </p>
            </div>
            <div aria-live="polite" className="text-sm empty:hidden">
                {busy && (
                    <p className="text-muted-foreground">
                        Confirm on your phone. Finding your location can take a
                        few seconds.
                    </p>
                )}
                {result && (
                    <div className="grid gap-1">
                        <p className="font-medium">
                            {result.isRepeat
                                ? `Already recorded at ${formatTime(result.time)}.`
                                : `${DONE[result.action]} at ${formatTime(result.time)}.`}
                        </p>
                        {result.isOutside && !result.isRepeat && (
                            <p className="text-gold-ink">
                                You were not seen at a work site or on the
                                office network. Your company will check this
                                entry.
                            </p>
                        )}
                        {result.message && !result.isRepeat && (
                            <p className="text-gold-ink">{result.message}</p>
                        )}
                    </div>
                )}
                <InputError message={error} />
            </div>
        </div>
    );
}

function RegisterPhone({ company }: { company: string }) {
    const [isOpen, setIsOpen] = useState(false);
    const [agreed, setAgreed] = useState(false);
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();

    const register = async () => {
        setBusy(true);
        setError(undefined);

        try {
            const { options: json } = await send<{ options: CreationJson }>(
                phoneOptions.url(),
                { agreed, password },
            );

            await send(storePhone.url(), {
                credential: await createCredential(json),
            });
            reload();
        } catch (failure) {
            setError(messageOf(failure));
        } finally {
            setBusy(false);
        }
    };

    if (!isOpen) {
        return (
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <Button type="button" onClick={() => setIsOpen(true)}>
                    <Fingerprint />
                    Register this phone
                </Button>
                <p className={muted}>
                    Do this once, on the phone you bring to work. After that you
                    can time in and out here.
                </p>
            </div>
        );
    }

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                void register();
            }}
        >
            <div className="grid max-w-[80ch] gap-3 text-sm">
                <p className="font-medium">What is recorded, and why</p>
                <ul className="grid list-disc gap-1.5 pl-5 text-muted-foreground">
                    <li>
                        Each time you time in or out, your phone gives its
                        location once. It is not followed at any other time.
                    </li>
                    <li>
                        Saved: that location, the time, the distance to the work
                        site, how precise the location is, and your internet
                        (IP) address.
                    </li>
                    <li>
                        {company} uses this to confirm that you were at work and
                        to fill in your attendance. Only the account owner of{' '}
                        {company} can see it.
                    </li>
                    <li>
                        Your fingerprint or face stays on your phone. Kinsena
                        and {company} never receive it.
                    </li>
                    <li>
                        If you do not agree, ask your HR contact to record your
                        attendance another way.
                    </li>
                </ul>
            </div>
            <CheckboxField
                id="agreed"
                label="I have read this and agree"
                checked={agreed}
                onCheckedChange={setAgreed}
            />
            <Field
                id="clock-password"
                label="Your portal password"
                hint="So that nobody else can register a phone in your name."
                className="sm:max-w-sm"
            >
                {(control) => (
                    <PasswordInput
                        {...control}
                        autoComplete="current-password"
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                    />
                )}
            </Field>
            <div className="grid justify-items-start gap-3">
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        disabled={busy || !agreed || password === ''}
                    >
                        {busy && <Spinner />}
                        Register this phone
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={busy}
                        onClick={() => setIsOpen(false)}
                    >
                        Cancel
                    </Button>
                </div>
                <div aria-live="polite">
                    <InputError message={error} />
                </div>
            </div>
        </form>
    );
}
