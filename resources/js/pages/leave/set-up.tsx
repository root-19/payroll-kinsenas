import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/data/empty-state';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import InputError from '@/components/input-error';
import { NoLeaveTypes } from '@/components/leave/no-leave-types';
import { TypeSwitch } from '@/components/leave/type-switch';
import { YearSelect } from '@/components/leave/year-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index as leaveTypesIndex } from '@/routes/company/leave-types';
import { index, setUp } from '@/routes/leave/balances';
import { store } from '@/routes/leave/balances/set-up';
import type { SelectOption } from '@/types';

type Row = {
    employee_id: number;
    leave_type_id: number;
    name: string;
    days: number;
    reason: string;
    /** Something to look at, such as a missing date. */
    check: string | null;
    selected: boolean;
};

type Props = {
    rows: Row[];
    leaveTypes: {
        id: number;
        name: string;
        days: number;
        law: string | null;
    }[];
    hasEmployees: boolean;
    isClosed: boolean;
    year: string;
    years: SelectOption[];
};

const STEP = 50;
const keyOf = (row: Row) => `${row.employee_id}-${row.leave_type_id}`;

const NOTES: Record<string, string> = {
    'service-incentive':
        'The law does not require this for people who already get 5 or more days of paid vacation leave. Clear them if that is the case.',
    'solo-parent':
        'Only for solo parents with a valid ID. Select the people who gave you one.',
};

export default function SetUpBalances(props: Props) {
    return (
        <>
            <Head title="Set up balances" />
            <Page
                title="Set up balances"
                description={
                    <>
                        The days come from the rules of each{' '}
                        <Link
                            href={leaveTypesIndex()}
                            className="underline underline-offset-4 hover:text-foreground"
                        >
                            leave type
                        </Link>
                        . Change them where needed. Nothing is saved until you
                        press Save balances.
                    </>
                }
                actions={
                    <YearSelect
                        url={setUp.url()}
                        year={props.year}
                        years={props.years}
                    />
                }
            >
                <Content key={props.year} {...props} />
            </Page>
        </>
    );
}

function Content({ rows, leaveTypes, hasEmployees, isClosed, year }: Props) {
    const back = (
        <Button asChild variant="outline">
            <Link href={index({ query: { year } })}>Back to balances</Link>
        </Button>
    );

    if (leaveTypes.length === 0) {
        return <NoLeaveTypes />;
    }

    if (isClosed || !hasEmployees || rows.length === 0) {
        return (
            <EmptyState
                title={
                    isClosed
                        ? `Leave for ${year} is closed`
                        : hasEmployees
                          ? `All balances for ${year} are set up`
                          : 'No employees yet'
                }
                actions={back}
            >
                {!isClosed &&
                    hasEmployees &&
                    'To change one, open the employee and adjust the balance.'}
            </EmptyState>
        );
    }

    return <Review rows={rows} leaveTypes={leaveTypes} year={year} />;
}

function Review({
    rows,
    leaveTypes,
    year,
}: Pick<Props, 'rows' | 'leaveTypes' | 'year'>) {
    const form = useForm({
        entries: Object.fromEntries(
            rows.map((row) => [
                keyOf(row),
                { selected: row.selected, days: String(row.days) },
            ]),
        ),
    });
    const { entries } = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const [sentKeys, setSentKeys] = useState<string[]>([]);
    const types = leaveTypes
        .map((type) => ({
            ...type,
            count: rows.filter((row) => row.leave_type_id === type.id).length,
        }))
        .filter(({ count }) => count > 0);
    const [typeId, setTypeId] = useState(types[0].id);
    const [limit, setLimit] = useState(STEP);

    const type = types.find(({ id }) => id === typeId) ?? types[0];
    const ofType = rows.filter((row) => row.leave_type_id === type.id);
    const selected = rows.filter((row) => entries[keyOf(row)].selected);
    const selectedOfType = ofType.filter((row) => entries[keyOf(row)].selected);

    const change = (
        keys: string[],
        changes: Partial<{ selected: boolean; days: string }>,
    ) =>
        form.setData((current) => ({
            entries: {
                ...current.entries,
                ...Object.fromEntries(
                    keys.map((key) => [
                        key,
                        { ...current.entries[key], ...changes },
                    ]),
                ),
            },
        }));

    form.transform(({ entries: values }) => ({
        year,
        rows: selected.map((row) => ({
            employee_id: row.employee_id,
            leave_type_id: row.leave_type_id,
            days: values[keyOf(row)].days,
        })),
    }));

    const submit = (element: HTMLFormElement) => {
        const keys = selected.map(keyOf);

        setSentKeys(keys);
        form.post(store.url(), {
            preserveScroll: true,
            onError: (failed) => {
                const first = Object.keys(failed)
                    .map((name) => keys[Number(name.split('.')[1])])
                    .find(Boolean);
                const row = rows.find((item) => keyOf(item) === first);

                if (row) {
                    // The mistake may be on another leave type, far down.
                    setTypeId(row.leave_type_id);
                    setLimit(rows.length);
                }

                focusFirstError(element);
            },
        });
    };

    return (
        <form
            noValidate
            aria-label="Balances to set up"
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                submit(event.currentTarget);
            }}
        >
            <TypeSwitch
                types={types}
                value={type.id}
                onChange={(id) => {
                    setTypeId(id);
                    setLimit(STEP);
                }}
            />
            <InputError message={errors.rows ?? errors.year} role="alert" />
            <div className="rounded-lg border bg-card">
                {type.law && NOTES[type.law] && (
                    <p className="max-w-[90ch] px-4 pt-4 text-sm text-muted-foreground">
                        {NOTES[type.law]}
                    </p>
                )}
                <div className="flex items-center gap-3 border-b px-4 py-3 text-sm">
                    <Checkbox
                        id="select-all"
                        checked={selectedOfType.length === ofType.length}
                        onCheckedChange={(checked) =>
                            change(ofType.map(keyOf), {
                                selected: checked === true,
                            })
                        }
                    />
                    <label htmlFor="select-all">
                        Select all for {type.name}
                    </label>
                </div>
                <ul className="divide-y text-sm">
                    {ofType.slice(0, limit).map((row) => {
                        const key = keyOf(row);
                        const entry = entries[key];
                        const error =
                            errors[`rows.${sentKeys.indexOf(key)}.days`];

                        return (
                            <li
                                key={key}
                                className="grid grid-cols-[1rem_minmax(0,1fr)_6rem] items-center gap-x-3 gap-y-1 px-4 py-2.5 md:grid-cols-[1rem_minmax(0,18rem)_6rem_minmax(0,1fr)]"
                            >
                                <Checkbox
                                    aria-label={`Include ${row.name}`}
                                    checked={entry.selected}
                                    onCheckedChange={(checked) =>
                                        change([key], {
                                            selected: checked === true,
                                        })
                                    }
                                />
                                <span className="font-medium wrap-anywhere">
                                    {row.name}
                                </span>
                                <Input
                                    aria-label={`Days for ${row.name}`}
                                    inputMode="decimal"
                                    maxLength={6}
                                    className="text-right tabular-nums"
                                    disabled={!entry.selected}
                                    value={entry.days}
                                    aria-invalid={error ? true : undefined}
                                    aria-describedby={`${key}-why`}
                                    onChange={(event) =>
                                        change([key], {
                                            days: event.target.value,
                                        })
                                    }
                                />
                                <div
                                    id={`${key}-why`}
                                    className="col-span-2 col-start-2 text-muted-foreground md:col-span-1 md:col-start-auto"
                                >
                                    {row.reason}{' '}
                                    {row.check && (
                                        <span className="text-gold-ink">
                                            {row.check}
                                        </span>
                                    )}
                                    <InputError message={error} />
                                </div>
                            </li>
                        );
                    })}
                </ul>
                {ofType.length > limit && (
                    <div className="border-t px-4 py-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setLimit(limit + STEP)}
                        >
                            Show more ({ofType.length - limit} left)
                        </Button>
                    </div>
                )}
                <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-b-lg border-t bg-card px-4 py-3">
                    <p
                        aria-live="polite"
                        className="text-sm text-muted-foreground"
                    >
                        {selected.length} of {rows.length} selected, all leave
                        types
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={index({ query: { year } })}>
                                Cancel
                            </Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || selected.length === 0}
                        >
                            {form.processing && <Spinner />}
                            Save balances
                        </Button>
                    </div>
                </div>
            </div>
        </form>
    );
}

SetUpBalances.layout = {
    breadcrumbs: [
        { title: 'Leave Balances', href: index() },
        { title: 'Set up balances', href: setUp() },
    ],
};
