import { Head, useForm } from '@inertiajs/react';
import { LocateFixed, Plus, X } from 'lucide-react';
import { lazy, Suspense, useMemo, useState, useSyncExternalStore } from 'react';
import TimeClockController from '@/actions/App/Http/Controllers/Company/TimeClockController';
import { EmptyState } from '@/components/data/empty-state';
import { CheckboxField, Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { readLocation } from '@/lib/time-clock';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/company/time-clock';

const SiteMap = lazy(() => import('@/components/time-clock/site-map'));

type Site = {
    id: number | null;
    name: string;
    latitude: number | null;
    longitude: number | null;
    radius_m: number | string;
};

type Settings = {
    is_enabled: boolean;
    outside_rule: 'flag' | 'block';
    sites: Site[];
    networks: string[];
};

type Props = {
    /** False until the migration has been run. */
    isReady: boolean;
    isSaved: boolean;
    settings: Settings;
    /** The internet connection this page was opened from. */
    network: { value: string; isPublic: boolean } | null;
};

const DEFAULT_RADIUS = 150;

const mapFallback = (
    <div className="flex h-80 items-center justify-center rounded-lg border sm:h-[26rem]">
        <Spinner />
    </div>
);

export default function TimeClock({
    isReady,
    isSaved,
    settings,
    network,
}: Props) {
    return (
        <>
            <Head title="Time Clock" />
            <Page
                title="Time Clock"
                description={
                    isSaved || !isReady
                        ? 'Employees time in and out on their own phone, from the employee portal.'
                        : 'Employees time in and out on their own phone, from the employee portal. Put your office on the map, change what differs, then save.'
                }
            >
                {isReady ? (
                    <SettingsForm settings={settings} network={network} />
                ) : (
                    <EmptyState title="The time clock isn’t available yet">
                        Run the latest database migration, then reload this
                        page.
                    </EmptyState>
                )}
            </Page>
        </>
    );
}

function SettingsForm({
    settings,
    network,
}: Pick<Props, 'settings' | 'network'>) {
    const form = useForm<Settings>(settings);
    const { data, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const [chosen, setChosen] = useState(0);
    const [locating, setLocating] = useState(false);
    const [locationError, setLocationError] = useState<string>();
    // The map library needs a window, which the server does not have.
    const isInBrowser = useSyncExternalStore(
        () => () => {},
        () => true,
        () => false,
    );
    const selected = Math.min(chosen, data.sites.length - 1);

    const mapSites = useMemo(
        () =>
            data.sites.map(({ name, latitude, longitude, radius_m }) =>
                latitude === null || longitude === null
                    ? null
                    : {
                          name,
                          latitude,
                          longitude,
                          radius: Math.max(0, Number(radius_m) || 0),
                      },
            ),
        [data.sites],
    );

    const changeSites = (sites: Site[]) => {
        form.setData('sites', sites);
        form.clearErrors();
    };
    const changeSite = (index: number, changes: Partial<Site>) =>
        changeSites(
            data.sites.map((site, position) =>
                position === index ? { ...site, ...changes } : site,
            ),
        );
    const changeNetworks = (networks: string[]) => {
        form.setData('networks', networks);
        form.clearErrors();
    };
    const place = (latitude: number, longitude: number) =>
        changeSite(selected, {
            latitude: Number(latitude.toFixed(6)),
            longitude: Number(longitude.toFixed(6)),
        });
    const useCurrentLocation = async () => {
        setLocating(true);
        setLocationError(undefined);
        const reading = await readLocation();
        setLocating(false);

        if (reading) {
            place(reading.latitude, reading.longitude);
        } else {
            setLocationError(
                'Your location is not available. Allow it in the browser, or click the place on the map.',
            );
        }
    };

    return (
        <form
            noValidate
            className="grid gap-6"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                form.submit(TimeClockController.update(), {
                    preserveScroll: true,
                    // New sites come back with their ids.
                    onSuccess: ({ props }) => {
                        const saved = (props as unknown as Props).settings;
                        form.setDefaults(saved);
                        form.setData(saved);
                    },
                    onError: (failed) => {
                        const wrong = Object.keys(failed)
                            .map((key) => /^sites\.(\d+)\./.exec(key)?.[1])
                            .find(Boolean);

                        if (wrong) {
                            setChosen(Number(wrong));
                        }
                        focusFirstError(element);
                    },
                });
            }}
        >
            <section className="grid gap-5 rounded-lg border bg-card p-5">
                <CheckboxField
                    id="is_enabled"
                    label="Let employees time in and out from the portal"
                    hint="Each employee needs a portal login and registers one phone. They confirm with the fingerprint, face or PIN of that phone. Times go to Daily Attendance."
                    checked={data.is_enabled}
                    onCheckedChange={(checked) =>
                        form.setData('is_enabled', checked)
                    }
                />
                <Field
                    id="outside_rule"
                    label="When someone is not at a work site or on the office network"
                    error={errors.outside_rule}
                    hint={
                        data.outside_rule === 'flag'
                            ? 'The time counts. It is marked in the Time Clock Log for you to check.'
                            : 'The time is not recorded. The employee sees why and can try again.'
                    }
                    className="sm:max-w-md"
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={data.outside_rule}
                            onValueChange={(value) =>
                                form.setData(
                                    'outside_rule',
                                    value as Settings['outside_rule'],
                                )
                            }
                            options={[
                                {
                                    value: 'flag',
                                    label: 'Accept and mark for review',
                                },
                                { value: 'block', label: 'Do not accept' },
                            ]}
                        />
                    )}
                </Field>
            </section>

            <section className="grid gap-4 rounded-lg border bg-card p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 className="font-medium">Work sites</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Choose a site, then click its place on the map or
                            drag the pin.
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            changeSites([
                                ...data.sites,
                                {
                                    id: null,
                                    name:
                                        data.sites.length === 0
                                            ? 'Main office'
                                            : '',
                                    latitude: null,
                                    longitude: null,
                                    radius_m: DEFAULT_RADIUS,
                                },
                            ]);
                            setChosen(data.sites.length);
                        }}
                    >
                        <Plus />
                        Add site
                    </Button>
                </div>
                <InputError message={errors.sites} />
                {data.sites.length > 0 && (
                    <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                        <ul className="grid gap-3">
                            {data.sites.map((site, index) => (
                                <SiteFields
                                    key={site.id ?? `new-${index}`}
                                    index={index}
                                    site={site}
                                    isSelected={index === selected}
                                    errors={errors}
                                    onSelect={() => setChosen(index)}
                                    onChange={(changes) =>
                                        changeSite(index, changes)
                                    }
                                    onRemove={() =>
                                        changeSites(
                                            data.sites.filter(
                                                (_, position) =>
                                                    position !== index,
                                            ),
                                        )
                                    }
                                />
                            ))}
                        </ul>
                        <div className="grid min-w-0 gap-3">
                            {isInBrowser ? (
                                <Suspense fallback={mapFallback}>
                                    <SiteMap
                                        sites={mapSites}
                                        selected={selected}
                                        onPlace={place}
                                    />
                                </Suspense>
                            ) : (
                                mapFallback
                            )}
                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={locating}
                                    onClick={() => void useCurrentLocation()}
                                >
                                    {locating ? <Spinner /> : <LocateFixed />}
                                    Use my current location
                                </Button>
                                <InputError message={locationError} />
                            </div>
                        </div>
                    </div>
                )}
            </section>

            <section className="grid gap-4 rounded-lg border bg-card p-5">
                <div>
                    <h2 className="font-medium">
                        Office network{' '}
                        <span className="font-normal text-muted-foreground">
                            (optional)
                        </span>
                    </h2>
                    <p className="mt-1 max-w-[90ch] text-sm text-muted-foreground">
                        Someone on the office Wi-Fi counts as being at work,
                        also when their phone gives no location. This works best
                        with a fixed IP address. Ask your internet provider if
                        yours changes.
                    </p>
                </div>
                {data.networks.length > 0 && (
                    <ul className="grid gap-2 sm:max-w-md">
                        {data.networks.map((value, index) => {
                            const error = errors[`networks.${index}`];

                            return (
                                <li key={index} className="grid gap-1">
                                    <div className="flex gap-2">
                                        <Input
                                            aria-label={`Office network ${index + 1}`}
                                            aria-invalid={
                                                error ? true : undefined
                                            }
                                            value={value}
                                            placeholder="203.0.113.7"
                                            maxLength={50}
                                            onChange={(event) =>
                                                changeNetworks(
                                                    data.networks.map(
                                                        (old, position) =>
                                                            position === index
                                                                ? event.target.value.trim()
                                                                : old,
                                                    ),
                                                )
                                            }
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove network ${value}`}
                                            onClick={() =>
                                                changeNetworks(
                                                    data.networks.filter(
                                                        (_, position) =>
                                                            position !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <X />
                                        </Button>
                                    </div>
                                    <InputError message={error} />
                                </li>
                            );
                        })}
                    </ul>
                )}
                <InputError message={errors.networks} />
                <div className="flex flex-wrap gap-2">
                    {network && !data.networks.includes(network.value) && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                changeNetworks([
                                    ...data.networks,
                                    network.value,
                                ])
                            }
                        >
                            Add this network ({network.value})
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => changeNetworks([...data.networks, ''])}
                    >
                        <Plus />
                        Type an address
                    </Button>
                </div>
                {network && !network.isPublic && (
                    <p className="text-sm text-gold-ink">
                        {network.value} is a local address, so it does not
                        identify your office internet. Add the network after
                        Kinsena is online, from a computer in the office.
                    </p>
                )}
            </section>

            <div>
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    Save time clock
                </Button>
            </div>
        </form>
    );
}

function SiteFields({
    index,
    site,
    isSelected,
    errors,
    onSelect,
    onChange,
    onRemove,
}: {
    index: number;
    site: Site;
    isSelected: boolean;
    errors: Record<string, string | undefined>;
    onSelect: () => void;
    onChange: (changes: Partial<Site>) => void;
    onRemove: () => void;
}) {
    const id = `site-${index}`;
    const at = (field: string) => errors[`sites.${index}.${field}`];
    const placeError = at('latitude') ?? at('longitude') ?? at('id');

    return (
        <li
            className={cn(
                'grid gap-3 rounded-lg border p-4',
                isSelected && 'border-gold-ink',
            )}
            onFocusCapture={onSelect}
        >
            <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
                <Field id={`${id}-name`} label="Name" error={at('name')}>
                    {(control) => (
                        <Input
                            {...control}
                            value={site.name}
                            maxLength={100}
                            onChange={(event) =>
                                onChange({ name: event.target.value })
                            }
                        />
                    )}
                </Field>
                <Field
                    id={`${id}-radius`}
                    label="Radius (metres)"
                    error={at('radius_m')}
                >
                    {(control) => (
                        <Input
                            {...control}
                            inputMode="numeric"
                            value={site.radius_m}
                            maxLength={4}
                            onChange={(event) =>
                                onChange({ radius_m: event.target.value })
                            }
                        />
                    )}
                </Field>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <p className="text-muted-foreground tabular-nums">
                    {site.latitude === null || site.longitude === null
                        ? 'Not on the map yet'
                        : `${site.latitude.toFixed(5)}, ${site.longitude.toFixed(5)}`}
                </p>
                <div className="flex gap-1">
                    {!isSelected && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={onSelect}
                        >
                            Show on map
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label={`Remove ${site.name || 'site'}`}
                        onClick={onRemove}
                    >
                        Remove
                    </Button>
                </div>
            </div>
            <InputError message={placeError} />
        </li>
    );
}

TimeClock.layout = {
    breadcrumbs: [{ title: 'Time Clock', href: edit() }],
};
