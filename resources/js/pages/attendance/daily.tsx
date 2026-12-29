import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import { useRef, useState } from 'react';
import { AttendanceRules } from '@/components/attendance/attendance-rules';
import type { Entry } from '@/components/attendance/daily-entry';
import {
    isSameEntry,
    scheduleOf,
    startingEntry,
    withStatus,
} from '@/components/attendance/daily-entry';
import { DAILY_TRACKS, DailyRow } from '@/components/attendance/daily-row';
import { LeaveDialog } from '@/components/attendance/leave-dialog';
import { EmptyState } from '@/components/data/empty-state';
import { SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { shiftEnd } from '@/lib/attendance';
import { addDays, formatDate, formatWeekday } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { show, update } from '@/routes/attendance/daily';
import { index as shiftsPage } from '@/routes/attendance/shifts';
import { create as addEmployee } from '@/routes/employees';
import type { DailyRow as Row, SelectOption } from '@/types';

const PER_PAGE = 25;
const ALL = 'all';
const NOT_SAVED = 'not_saved';
const NO_SHIFT = 'no_shift';

type Props = {
    date: string;
    today: string;
    /** Minutes since midnight of the date shown. */
    now: number;
    holiday: { name: string; label: string } | null;
    rows: Row[];
    hasEmployees: boolean;
    departments: { id: number; name: string }[];
    statuses: SelectOption[];
};

export default function DailyAttendance(props: Props) {
    const { date, holiday, rows, hasEmployees } = props;

    return (
        <>
            <Head title="Daily Attendance" />
            <Page
                title="Daily Attendance"
                description={
                    <>
                        {formatWeekday(date)}, {formatDate(date)}
                        {holiday &&
                            `. ${holiday.name}, ${holiday.label.toLowerCase()}`}
                    </>
                }
            >
                {rows.length > 0 ? (
                    // Another day starts with a fresh form.
                    <DaySheet key={date} {...props} />
                ) : (
                    <>
                        <DatePicker date={date} today={props.today} />
                        {hasEmployees ? (
                            <EmptyState title="Nobody was employed on this date">
                                Dates before someone was hired or after they
                                left are not listed.
                            </EmptyState>
                        ) : (
                            <EmptyState
                                title="No employees yet"
                                actions={
                                    <Button asChild>
                                        <Link href={addEmployee()}>
                                            Add employee
                                        </Link>
                                    </Button>
                                }
                            >
                                Add your employees and assign their shifts to
                                record attendance.
                            </EmptyState>
                        )}
                    </>
                )}
            </Page>
        </>
    );
}

function DatePicker({ date, today }: { date: string; today: string }) {
    const [isFuture, setIsFuture] = useState(false);

    const go = (next: string) => {
        setIsFuture(next > today);

        // While typing a year the value is a date such as 0002-12-14.
        if (next >= '2000-01-02' && next <= today && next !== date) {
            router.get(show.url({ query: { date: next } }));
        }
    };

    return (
        <div className="grid gap-1.5">
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Previous day"
                    onClick={() => go(addDays(date, -1))}
                >
                    <ChevronLeft />
                </Button>
                <Input
                    key={date}
                    type="date"
                    aria-label="Date"
                    className="w-40"
                    defaultValue={date}
                    max={today}
                    aria-invalid={isFuture || undefined}
                    onChange={(event) => go(event.target.value)}
                />
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Next day"
                    disabled={date >= today}
                    onClick={() => go(addDays(date, 1))}
                >
                    <ChevronRight />
                </Button>
                {date !== today && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => go(today)}
                    >
                        Today
                    </Button>
                )}
            </div>
            <InputError
                role="alert"
                message={
                    isFuture
                        ? 'Attendance cannot be recorded for a future date.'
                        : undefined
                }
            />
        </div>
    );
}

function DaySheet({ date, today, now, rows, departments, statuses }: Props) {
    const [edits, setEdits] = useState<Record<number, Entry>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [selected, setSelected] = useState<number[]>([]);
    const [search, setSearch] = useState('');
    const [department, setDepartment] = useState(ALL);
    const [status, setStatus] = useState(ALL);
    const [page, setPage] = useState(1);
    const [processing, setProcessing] = useState(false);
    const list = useRef<HTMLDivElement>(null);
    const warning = useLeaveWarning(Object.keys(edits).length > 0);

    const entryOf = (row: Row) => edits[row.id] ?? startingEntry(row);
    // Suggestions count too: they are not recorded yet.
    const isUnsaved = (row: Row) =>
        row.record === null ? entryOf(row).status !== '' : row.id in edits;

    const words = search
        .toLowerCase()
        .split(/[\s,]+/)
        .filter(Boolean);
    // Filter by what is saved or suggested, so that a row stays in place while
    // it is being edited.
    const matches = (row: Row) =>
        words.every((word) =>
            `${row.name} ${row.employee_number}`.toLowerCase().includes(word),
        ) &&
        (department === ALL || String(row.department_id) === department) &&
        (status === ALL ||
            (status === NOT_SAVED
                ? row.record === null
                : status === NO_SHIFT
                  ? row.schedule.shift === null
                  : (row.record ?? row.suggestion)?.status === status));

    const isFiltered = search !== '' || department !== ALL || status !== ALL;
    const shown = rows.filter(matches);
    const lastPage = Math.max(1, Math.ceil(shown.length / PER_PAGE));
    const currentPage = Math.min(page, lastPage);
    const pageRows = shown.slice(
        (currentPage - 1) * PER_PAGE,
        currentPage * PER_PAGE,
    );
    const unsaved = shown.filter(isUnsaved);
    const hiddenEdits = rows.filter(
        (row) => row.id in edits && !shown.includes(row),
    ).length;
    const picked = shown.filter(({ id }) => selected.includes(id));
    const withoutShift = rows.filter(
        ({ schedule }) => schedule.shift === null,
    ).length;
    const saved = rows.filter(({ record }) => record !== null).length;

    const change = (changes: [Row, Entry][]) => {
        setEdits((current) => {
            const next = { ...current };

            for (const [row, entry] of changes) {
                if (isSameEntry(entry, startingEntry(row))) {
                    delete next[row.id];
                } else {
                    next[row.id] = entry;
                }
            }

            return next;
        });
        setErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(
                    ([key]) =>
                        !changes.some(([row]) =>
                            key.startsWith(`rows.${row.id}.`),
                        ),
                ),
            ),
        );
    };

    const mark = (next: Entry['status']) => {
        change(
            picked.map((row) => {
                const entry = entryOf(row);

                return [
                    row,
                    withStatus(entry, next, scheduleOf(row, entry), now),
                ];
            }),
        );
        setSelected([]);
    };

    const missingTimeOut = picked.filter((row) => {
        const entry = entryOf(row);
        const { shift } = scheduleOf(row, entry);

        return (
            entry.status === 'present' &&
            entry.time_in &&
            !entry.time_out &&
            shift &&
            now >= shiftEnd(shift)
        );
    });

    const fillTimeOut = () => {
        change(
            missingTimeOut.map((row) => {
                const entry = entryOf(row);

                return [
                    row,
                    {
                        ...entry,
                        time_out: scheduleOf(row, entry).shift?.ends_at ?? '',
                    },
                ];
            }),
        );
        setSelected([]);
    };

    const save = () => {
        const sent = unsaved;

        router.put(
            update.url(),
            {
                date,
                rows: Object.fromEntries(
                    sent.map((row) => {
                        const entry = entryOf(row);

                        return [
                            row.id,
                            { ...entry, status: entry.status || null },
                        ];
                    }),
                ),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setErrors({});
                    setSelected([]);
                    setEdits((current) =>
                        Object.fromEntries(
                            Object.entries(current).filter(
                                ([id]) =>
                                    !sent.some((row) => String(row.id) === id),
                            ),
                        ),
                    );
                },
                onError: (messages) => {
                    setErrors(messages);
                    const first = shown.findIndex((row) =>
                        Object.keys(messages).some((key) =>
                            key.startsWith(`rows.${row.id}.`),
                        ),
                    );

                    if (first >= 0) {
                        setPage(Math.floor(first / PER_PAGE) + 1);
                    }

                    if (list.current) {
                        focusFirstError(list.current);
                    }
                },
            },
        );
    };

    const errorsOf = (id: number) =>
        Object.fromEntries(
            Object.entries(errors).flatMap(([key, message]) =>
                key.startsWith(`rows.${id}.`)
                    ? [[key.slice(`rows.${id}.`.length), message]]
                    : [],
            ),
        );
    const generalErrors = Object.entries(errors).filter(
        ([key]) => !/^rows\.\d+\./.test(key),
    );
    const isPageSelected =
        pageRows.length > 0 &&
        pageRows.every(({ id }) => selected.includes(id));

    return (
        <>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <DatePicker date={date} today={today} />
                <p className="self-center text-sm text-muted-foreground">
                    {saved} of {rows.length} recorded
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2" role="search">
                <div className="relative w-full sm:w-72">
                    <Search
                        className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(1);
                        }}
                        placeholder="Search name or employee ID"
                        aria-label="Search name or employee ID"
                        className="pl-9"
                    />
                </div>
                <SelectInput
                    aria-label="Department"
                    className="w-auto max-w-full min-w-36 max-sm:flex-1"
                    value={department}
                    onValueChange={(value) => {
                        setDepartment(value);
                        setPage(1);
                    }}
                    options={[
                        { value: ALL, label: 'All departments' },
                        ...departments.map(({ id, name }) => ({
                            value: String(id),
                            label: name,
                        })),
                    ]}
                />
                <SelectInput
                    aria-label="Status"
                    className="w-auto max-w-full min-w-36 max-sm:flex-1"
                    value={status}
                    onValueChange={(value) => {
                        setStatus(value);
                        setPage(1);
                    }}
                    options={[
                        { value: ALL, label: 'Any status' },
                        ...statuses,
                        { value: NOT_SAVED, label: 'Not saved yet' },
                        { value: NO_SHIFT, label: 'No shift' },
                    ]}
                />
                {isFiltered && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            setSearch('');
                            setDepartment(ALL);
                            setStatus(ALL);
                        }}
                    >
                        Clear
                    </Button>
                )}
            </div>

            {withoutShift > 0 && (
                <p className="text-sm">
                    {withoutShift === 1
                        ? '1 person has no shift on this date, so the times are not filled in and late is not counted.'
                        : `${withoutShift} people have no shift on this date, so their times are not filled in and late is not counted.`}{' '}
                    <Link
                        href={shiftsPage({ query: { shift: 'none' } })}
                        className="underline underline-offset-4"
                    >
                        Assign shifts
                    </Link>
                </p>
            )}

            {shown.length === 0 ? (
                <EmptyState title="No employees match your search or filters" />
            ) : (
                <div
                    ref={list}
                    className="@container rounded-lg border bg-card"
                >
                    <div
                        className={cn(
                            'flex min-h-11 flex-wrap items-center gap-x-2.5 gap-y-2 border-b px-4 py-1.5 text-sm font-medium text-muted-foreground',
                            picked.length === 0 && '@min-[70.5rem]:grid',
                            DAILY_TRACKS,
                        )}
                    >
                        <Checkbox
                            id="select-page"
                            aria-label="Select everyone on this page"
                            checked={isPageSelected}
                            onCheckedChange={(checked) =>
                                setSelected(
                                    checked === true
                                        ? pageRows.map(({ id }) => id)
                                        : [],
                                )
                            }
                        />
                        {picked.length > 0 ? (
                            <>
                                <span className="text-foreground">
                                    {picked.length} selected
                                </span>
                                {statuses.map(({ value, label }) => (
                                    <Button
                                        key={value}
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            mark(value as Entry['status'])
                                        }
                                    >
                                        {label}
                                    </Button>
                                ))}
                                {missingTimeOut.length > 0 && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={fillTimeOut}
                                    >
                                        Fill time out from shift
                                    </Button>
                                )}
                            </>
                        ) : (
                            <>
                                <label
                                    htmlFor="select-page"
                                    className="@min-[70.5rem]:hidden"
                                    aria-hidden="true"
                                >
                                    Select all
                                </label>
                                {[
                                    'Employee',
                                    'Shift',
                                    'Status',
                                    'Time in',
                                    'Break start',
                                    'Break end',
                                    'Time out',
                                    'Result',
                                ].map((heading) => (
                                    <span
                                        key={heading}
                                        aria-hidden="true"
                                        className="hidden @min-[70.5rem]:block"
                                    >
                                        {heading}
                                    </span>
                                ))}
                            </>
                        )}
                    </div>

                    <div className="divide-y">
                        {pageRows.map((row) => (
                            <DailyRow
                                key={row.id}
                                row={row}
                                entry={entryOf(row)}
                                isUnsaved={isUnsaved(row)}
                                isSelected={selected.includes(row.id)}
                                errors={errorsOf(row.id)}
                                statuses={statuses}
                                now={now}
                                onSelect={(checked) =>
                                    setSelected((current) =>
                                        checked
                                            ? [...current, row.id]
                                            : current.filter(
                                                  (id) => id !== row.id,
                                              ),
                                    )
                                }
                                onChange={(entry) => change([[row, entry]])}
                            />
                        ))}
                    </div>

                    <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-b-lg border-t bg-card px-4 py-3">
                        <div className="text-sm text-muted-foreground">
                            <p aria-live="polite">
                                {unsaved.length === 0
                                    ? 'Everything here is saved.'
                                    : 'Times are filled in from the shifts. Nothing is recorded until you save.'}
                            </p>
                            {hiddenEdits > 0 && (
                                <p>
                                    {hiddenEdits === 1
                                        ? '1 changed row is hidden by the filters and will not be saved.'
                                        : `${hiddenEdits} changed rows are hidden by the filters and will not be saved.`}
                                </p>
                            )}
                            {generalErrors.map(([key, message]) => (
                                <InputError
                                    key={key}
                                    role="alert"
                                    message={message}
                                />
                            ))}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {lastPage > 1 && (
                                <div className="flex items-center gap-1 text-sm text-muted-foreground">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label="Previous page"
                                        disabled={currentPage === 1}
                                        onClick={() => setPage(currentPage - 1)}
                                    >
                                        <ChevronLeft />
                                    </Button>
                                    <span className="px-1 tabular-nums">
                                        Page {currentPage} of {lastPage}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label="Next page"
                                        disabled={currentPage === lastPage}
                                        onClick={() => setPage(currentPage + 1)}
                                    >
                                        <ChevronRight />
                                    </Button>
                                </div>
                            )}
                            {Object.keys(edits).length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => {
                                        setEdits({});
                                        setErrors({});
                                    }}
                                >
                                    Undo changes
                                </Button>
                            )}
                            <Button
                                type="button"
                                disabled={processing || unsaved.length === 0}
                                onClick={save}
                            >
                                {processing && <Spinner />}
                                {unsaved.length === 0
                                    ? 'Save'
                                    : `Save ${unsaved.length} ${unsaved.length === 1 ? 'employee' : 'employees'}`}
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <AttendanceRules />
            <LeaveDialog warning={warning} />
        </>
    );
}

DailyAttendance.layout = {
    breadcrumbs: [{ title: 'Daily Attendance', href: show() }],
};
