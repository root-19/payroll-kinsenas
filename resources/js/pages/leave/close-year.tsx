import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import InputError from '@/components/input-error';
import { TypeSwitch } from '@/components/leave/type-switch';
import { YearSelect } from '@/components/leave/year-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDayMonth } from '@/lib/dates';
import { formatLeaveDays } from '@/lib/leave';
import { closeYear, index } from '@/routes/leave/balances';
import { store } from '@/routes/leave/balances/close-year';
import type { SelectOption } from '@/types';

type Row = {
    employee_id: number;
    leave_type_id: number;
    name: string;
    unused: number;
    carry: number;
    cash: number;
    note: string | null;
};

type Line = {
    id: number;
    name: string;
    type: string;
    unused: number;
    carried: number;
    cash: number;
    forfeited: number;
    was_edited: boolean;
    cash_paid: boolean;
};

type Props = {
    closing: {
        closed_by: string | null;
        closed_on: string | null;
        lines: Line[];
    } | null;
    blocker: string | null;
    rows: Row[];
    leaveTypes: { id: number; name: string; carry_expires: string | null }[];
    year: string;
    years: SelectOption[];
};

type Entry = { carry: string; cash: string };

const STEP = 50;
const keyOf = (row: Row) => `${row.employee_id}-${row.leave_type_id}`;
const round = (days: number) => Math.round(days * 100) / 100;

const lineColumns: Column<Line>[] = [
    { key: 'name', header: 'Employee', cell: ({ name }) => name },
    { key: 'type', header: 'Leave type', cell: ({ type }) => type },
    {
        key: 'unused',
        header: 'Unused',
        align: 'right',
        cell: ({ unused }) => unused,
    },
    {
        key: 'carried',
        header: 'Carried over',
        align: 'right',
        cell: ({ carried }) => carried,
    },
    {
        key: 'cash',
        header: 'Converted to cash',
        align: 'right',
        cell: ({ cash, cash_paid }) =>
            cash > 0 && !cash_paid ? `${cash}, to be paid` : cash,
    },
    {
        key: 'forfeited',
        header: 'Forfeited',
        align: 'right',
        cell: ({ forfeited }) => forfeited,
    },
    {
        key: 'edited',
        header: 'Changed by hand',
        cell: ({ was_edited }) => (was_edited ? 'Yes' : 'No'),
    },
];

export default function CloseLeaveYear(props: Props) {
    const { closing, blocker, rows, year } = props;

    return (
        <>
            <Head title="Close leave year" />
            <Page
                title={`Close leave year ${year}`}
                description={
                    closing
                        ? `Closed${closing.closed_on ? ` on ${formatDate(closing.closed_on)}` : ''}${closing.closed_by ? ` by ${closing.closed_by}` : ''}.`
                        : 'Unused days follow the rules of each leave type. You can change them for each person. After closing, nothing in this year can change.'
                }
                actions={
                    <YearSelect
                        url={closeYear.url()}
                        year={year}
                        years={props.years}
                    />
                }
            >
                {closing ? (
                    closing.lines.length === 0 ? (
                        <EmptyState title="Nobody had unused days" />
                    ) : (
                        <DataTable
                            label={`unused days of ${year}`}
                            columns={lineColumns}
                            rows={closing.lines}
                        />
                    )
                ) : blocker ? (
                    <EmptyState
                        title={blocker}
                        actions={
                            <Button asChild variant="outline">
                                <Link href={index({ query: { year } })}>
                                    Back to balances
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <Review
                        key={year}
                        rows={rows}
                        leaveTypes={props.leaveTypes}
                        year={year}
                    />
                )}
            </Page>
        </>
    );
}

function Review({
    rows,
    leaveTypes,
    year,
}: Pick<Props, 'rows' | 'leaveTypes' | 'year'>) {
    const form = useForm({
        entries: Object.fromEntries(
            rows.map((row): [string, Entry] => [
                keyOf(row),
                { carry: String(row.carry), cash: String(row.cash) },
            ]),
        ),
    });
    const { entries } = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const types = leaveTypes
        .map((type) => ({
            ...type,
            count: rows.filter((row) => row.leave_type_id === type.id).length,
        }))
        .filter(({ count }) => count > 0);
    const [typeId, setTypeId] = useState(types[0]?.id ?? 0);
    const [limit, setLimit] = useState(STEP);
    const [confirming, setConfirming] = useState(false);

    const type = types.find(({ id }) => id === typeId);
    const ofType = rows.filter((row) => row.leave_type_id === typeId);
    const nextYear = Number(year) + 1;

    const forfeited = (row: Row) =>
        round(
            row.unused -
                Number(entries[keyOf(row)].carry) -
                Number(entries[keyOf(row)].cash),
        );
    const isWrong = (row: Row) =>
        !(forfeited(row) >= 0) ||
        !(Number(entries[keyOf(row)].carry) >= 0) ||
        !(Number(entries[keyOf(row)].cash) >= 0);
    const total = (field: keyof Entry) =>
        round(
            rows.reduce(
                (sum, row) => sum + Number(entries[keyOf(row)][field]),
                0,
            ),
        );

    const change = (key: string, field: keyof Entry, value: string) =>
        form.setData((current) => ({
            entries: {
                ...current.entries,
                [key]: { ...current.entries[key], [field]: value },
            },
        }));

    form.transform(({ entries: values }) => ({
        year,
        rows: rows.map((row) => ({
            employee_id: row.employee_id,
            leave_type_id: row.leave_type_id,
            carry: values[keyOf(row)].carry || '0',
            cash: values[keyOf(row)].cash || '0',
        })),
    }));

    return (
        <form
            noValidate
            aria-label={`Unused days of ${year}`}
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                const wrong = rows.find(isWrong);

                if (wrong) {
                    setTypeId(wrong.leave_type_id);
                    setLimit(rows.length);
                    focusFirstError(event.currentTarget);
                } else {
                    setConfirming(true);
                }
            }}
        >
            {types.length > 0 && (
                <TypeSwitch
                    types={types}
                    value={typeId}
                    onChange={(id) => {
                        setTypeId(id);
                        setLimit(STEP);
                    }}
                />
            )}
            <div className="rounded-lg border bg-card">
                {rows.length === 0 && (
                    <p className="px-4 py-6 text-sm text-muted-foreground">
                        Nobody has unused days in {year}. You can still close
                        the year, so that nothing in it changes.
                    </p>
                )}
                {type && (
                    <>
                        <p className="border-b px-4 py-3 text-sm text-muted-foreground">
                            Carried days go to {nextYear}
                            {type.carry_expires &&
                                ` and can be used until ${formatDayMonth(`${nextYear}-${type.carry_expires}`)}`}
                            . Cash days are recorded for Payroll to pay. What is
                            left is forfeited.
                        </p>
                        <ul className="divide-y text-sm">
                            {ofType.slice(0, limit).map((row) => (
                                <ReviewRow
                                    key={keyOf(row)}
                                    row={row}
                                    entry={entries[keyOf(row)]}
                                    forfeited={forfeited(row)}
                                    isWrong={isWrong(row)}
                                    onChange={(field, value) =>
                                        change(keyOf(row), field, value)
                                    }
                                />
                            ))}
                        </ul>
                    </>
                )}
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
                <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-3 rounded-b-lg border-t bg-card px-4 py-3">
                    <Button asChild variant="outline">
                        <Link href={index()}>Cancel</Link>
                    </Button>
                    <Button type="submit">Close {year}</Button>
                </div>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Close leave for {year}?</DialogTitle>
                        <DialogDescription>
                            {formatLeaveDays(total('carry'))} carried over,{' '}
                            {formatLeaveDays(total('cash'))} converted to cash,{' '}
                            {formatLeaveDays(
                                round(
                                    rows.reduce(
                                        (sum, row) => sum + forfeited(row),
                                        0,
                                    ),
                                ),
                            )}{' '}
                            forfeited. You cannot undo this.
                        </DialogDescription>
                    </DialogHeader>
                    <InputError
                        message={Object.values(errors).find(Boolean)}
                        role="alert"
                    />
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Go back
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            disabled={form.processing}
                            onClick={() => form.post(store.url())}
                        >
                            {form.processing && <Spinner />}
                            Close {year}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </form>
    );
}

function ReviewRow({
    row,
    entry,
    forfeited,
    isWrong,
    onChange,
}: {
    row: Row;
    entry: Entry;
    forfeited: number;
    isWrong: boolean;
    onChange: (field: keyof Entry, value: string) => void;
}) {
    const id = keyOf(row);
    const input = (field: keyof Entry, label: string) => (
        <div className="grid gap-1">
            <label
                htmlFor={`${id}-${field}`}
                className="text-xs text-muted-foreground"
            >
                {label}
            </label>
            <Input
                id={`${id}-${field}`}
                inputMode="decimal"
                maxLength={6}
                className="text-right tabular-nums"
                value={entry[field]}
                aria-invalid={isWrong || undefined}
                aria-describedby={isWrong ? `${id}-error` : undefined}
                onChange={(event) => onChange(field, event.target.value)}
            />
        </div>
    );

    return (
        <li
            aria-label={row.name}
            className="grid grid-cols-3 items-end gap-x-3 gap-y-2 px-4 py-3 md:grid-cols-[minmax(0,1fr)_7rem_7rem_7rem]"
        >
            <div className="col-span-full self-center md:col-span-1">
                <p className="font-medium wrap-anywhere">{row.name}</p>
                <p className="text-muted-foreground">
                    {formatLeaveDays(row.unused)} unused.{' '}
                    {row.note && (
                        <span className="text-gold-ink">{row.note}</span>
                    )}
                </p>
                {isWrong && (
                    <InputError
                        id={`${id}-error`}
                        message={`Carry over and cash together can be 0 to ${row.unused}.`}
                    />
                )}
            </div>
            {input('carry', 'Carry over')}
            {input('cash', 'Cash')}
            <div className="grid gap-1">
                <span className="text-xs text-muted-foreground">Forfeited</span>
                <span className="flex h-9 items-center justify-end pr-3 tabular-nums">
                    {isWrong ? '' : forfeited}
                </span>
            </div>
        </li>
    );
}

CloseLeaveYear.layout = {
    breadcrumbs: [
        { title: 'Leave Balances', href: index() },
        { title: 'Close leave year', href: closeYear() },
    ],
};
