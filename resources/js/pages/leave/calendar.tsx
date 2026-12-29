import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useRef, useState } from 'react';
import { SelectInput } from '@/components/data/field';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import {
    daysBetween,
    formatDate,
    formatMonthYear,
    formatShortDate,
    formatWeekday,
    WEEKDAYS,
} from '@/lib/dates';
import { cn } from '@/lib/utils';
import { calendar } from '@/routes/leave';
import { show } from '@/routes/leave/requests';

type Entry = {
    /** The request. */
    id: number;
    name: string;
    type: string;
    code: string;
    half_day: string | null;
    is_pending: boolean;
};

type Holiday = { date: string; name: string; type: string };

type Props = {
    /** YYYY-MM */
    month: string;
    today: string;
    days: Record<string, Entry[] | undefined>;
    holidays: Holiday[];
    departments: { id: number; name: string }[];
    leaveTypes: { id: number; name: string }[];
    filters: { department: string | null; type: string | null };
};

const ALL = 'all';
/** Names that fit in a cell. */
const SHOWN = 3;

const addMonths = (month: string, count: number): string => {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + count, 1))
        .toISOString()
        .slice(0, 7);
};

/** Weeks from Monday to Sunday. Days of other months are null. */
const weeksOf = (month: string): (string | null)[][] => {
    const [year, number] = month.split('-').map(Number);
    const length = new Date(Date.UTC(year, number, 0)).getUTCDate();
    const lead = (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7;

    return Array.from({ length: Math.ceil((lead + length) / 7) }, (_, week) =>
        Array.from({ length: 7 }, (_day, weekday) => {
            const day = week * 7 + weekday - lead + 1;

            return day < 1 || day > length
                ? null
                : `${month}-${String(day).padStart(2, '0')}`;
        }),
    );
};

const people = (count: number): string =>
    count === 1 ? '1 person' : `${count} people`;

export default function LeaveCalendar(props: Props) {
    const { month, today, days, holidays, departments, leaveTypes, filters } =
        props;
    const [chosen, setChosen] = useState<string | null>(null);
    const grid = useRef<HTMLTableElement>(null);

    // Without a click: today, or the first day of another month.
    const selected = chosen?.startsWith(month)
        ? chosen
        : today.startsWith(month)
          ? today
          : `${month}-01`;
    const holidaysOn = (date: string) =>
        holidays.filter((holiday) => holiday.date === date);

    const visit = (changes: Record<string, string | null>) =>
        router.get(
            calendar.url(),
            Object.fromEntries(
                Object.entries({ month, ...filters, ...changes }).filter(
                    ([, value]) => value !== null,
                ),
            ) as Record<string, string>,
            { preserveState: true, preserveScroll: true, replace: true },
        );

    /** Arrow keys move by day and week, so Tab passes the grid in one step. */
    const move = (event: KeyboardEvent, date: string) => {
        const step = {
            ArrowLeft: -1,
            ArrowRight: 1,
            ArrowUp: -7,
            ArrowDown: 7,
        }[event.key];

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        const next = new Date(`${date}T00:00:00Z`);
        next.setUTCDate(next.getUTCDate() + step);
        const target = next.toISOString().slice(0, 10);

        if (target.startsWith(month)) {
            setChosen(target);
            grid.current
                ?.querySelector<HTMLElement>(`[data-date="${target}"]`)
                ?.focus();
        }
    };

    const listed = [
        ...new Set([...Object.keys(days), ...holidays.map(({ date }) => date)]),
    ].sort((a, b) => daysBetween(b, a));

    const filter = (
        key: 'department' | 'type',
        label: string,
        allLabel: string,
        items: { id: number; name: string }[],
    ) => (
        <SelectInput
            aria-label={label}
            className="w-auto max-w-full min-w-40 max-sm:flex-1"
            value={filters[key] ?? ALL}
            onValueChange={(value) =>
                visit({ [key]: value === ALL ? null : value })
            }
            options={[
                { value: ALL, label: allLabel },
                ...items.map(({ id, name }) => ({
                    value: String(id),
                    label: name,
                })),
            ]}
        />
    );

    return (
        <>
            <Head title="Leave Calendar" />
            <Page title="Leave Calendar">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Previous month"
                            onClick={() =>
                                visit({ month: addMonths(month, -1) })
                            }
                        >
                            <ChevronLeft />
                        </Button>
                        <h2
                            aria-live="polite"
                            className="min-w-40 text-center font-semibold tabular-nums"
                        >
                            {formatMonthYear(`${month}-01`)}
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Next month"
                            onClick={() =>
                                visit({ month: addMonths(month, 1) })
                            }
                        >
                            <ChevronRight />
                        </Button>
                        {!today.startsWith(month) && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => visit({ month: null })}
                            >
                                This month
                            </Button>
                        )}
                    </div>
                    <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                        {filter(
                            'department',
                            'Department',
                            'All departments',
                            departments,
                        )}
                        {filter(
                            'type',
                            'Leave type',
                            'All leave types',
                            leaveTypes,
                        )}
                    </div>
                </div>

                <div className="hidden items-start gap-5 md:grid xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="overflow-hidden rounded-lg border bg-card">
                        <table
                            ref={grid}
                            className="w-full table-fixed text-sm"
                        >
                            <caption className="sr-only">
                                Leave in {formatMonthYear(`${month}-01`)}. Use
                                the arrow keys to move between days.
                            </caption>
                            <thead>
                                <tr className="border-b text-left text-muted-foreground">
                                    {WEEKDAYS.map(({ value, short, long }) => (
                                        <th
                                            key={value}
                                            scope="col"
                                            abbr={long}
                                            className="px-2.5 py-2 font-medium"
                                        >
                                            {short}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {weeksOf(month).map((week, row) => (
                                    <tr
                                        key={row}
                                        className="divide-x border-b last:border-b-0"
                                    >
                                        {week.map((date, weekday) => (
                                            <td
                                                key={weekday}
                                                className={cn(
                                                    'h-28 p-0 align-top',
                                                    !date && 'bg-muted/40',
                                                )}
                                            >
                                                {date && (
                                                    <DayButton
                                                        date={date}
                                                        entries={
                                                            days[date] ?? []
                                                        }
                                                        holidays={holidaysOn(
                                                            date,
                                                        )}
                                                        isToday={date === today}
                                                        isSelected={
                                                            date === selected
                                                        }
                                                        onSelect={() =>
                                                            setChosen(date)
                                                        }
                                                        onKeyDown={(event) =>
                                                            move(event, date)
                                                        }
                                                    />
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <section
                        aria-live="polite"
                        aria-label="Selected day"
                        className="rounded-lg border bg-card p-5"
                    >
                        <DayDetails
                            date={selected}
                            entries={days[selected] ?? []}
                            holidays={holidaysOn(selected)}
                        />
                    </section>
                </div>

                <div className="grid gap-3 md:hidden">
                    {listed.length === 0 && (
                        <p className="rounded-lg border border-dashed px-5 py-8 text-sm">
                            No leave or holidays in{' '}
                            {formatMonthYear(`${month}-01`)}
                            {(filters.department ?? filters.type) &&
                                ' with these filters'}
                            .
                        </p>
                    )}
                    {listed.map((date) => (
                        <section
                            key={date}
                            aria-label={formatDate(date)}
                            className="rounded-lg border bg-card p-4"
                        >
                            <DayDetails
                                date={date}
                                entries={days[date] ?? []}
                                holidays={holidaysOn(date)}
                            />
                        </section>
                    ))}
                </div>

                <p className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-muted-foreground">
                    <span className="flex items-center gap-2">
                        <span className="h-4 w-7 rounded border bg-muted" />
                        Approved
                    </span>
                    <span className="flex items-center gap-2">
                        <span className="h-4 w-7 rounded border border-dashed border-foreground/50" />
                        Waiting for approval
                    </span>
                    <span>Rest days inside a leave are not shown.</span>
                </p>
            </Page>
        </>
    );
}

function DayButton({
    date,
    entries,
    holidays,
    isToday,
    isSelected,
    onSelect,
    onKeyDown,
}: {
    date: string;
    entries: Entry[];
    holidays: Holiday[];
    isToday: boolean;
    isSelected: boolean;
    onSelect: () => void;
    onKeyDown: (event: KeyboardEvent) => void;
}) {
    const label = [
        `${formatWeekday(date)}, ${formatDate(date)}`,
        isToday && 'today',
        ...holidays.map(({ name }) => name),
        entries.length > 0 && `${people(entries.length)} on leave`,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <button
            type="button"
            data-date={date}
            aria-label={label}
            aria-pressed={isSelected}
            tabIndex={isSelected ? 0 : -1}
            onClick={onSelect}
            onKeyDown={onKeyDown}
            className={cn(
                'flex h-full min-h-28 w-full flex-col items-stretch gap-1 p-1.5 text-left outline-none hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                isSelected && 'ring-2 ring-foreground/60 ring-inset',
            )}
        >
            <span className="flex items-baseline gap-1.5">
                <span
                    className={cn(
                        'grid size-6 shrink-0 place-items-center rounded-full text-[13px] tabular-nums',
                        isToday &&
                            'bg-foreground font-semibold text-background',
                    )}
                >
                    {Number(date.slice(8))}
                </span>
                {holidays.length > 0 && (
                    <span className="truncate text-xs text-muted-foreground">
                        {holidays.map(({ name }) => name).join(', ')}
                    </span>
                )}
            </span>
            {entries.slice(0, SHOWN).map((entry, index) => (
                <span
                    key={`${entry.id}-${index}`}
                    className={cn(
                        'flex justify-between gap-1 rounded px-1.5 py-0.5 text-xs',
                        entry.is_pending
                            ? 'border border-dashed border-foreground/50'
                            : 'bg-muted',
                    )}
                >
                    <span className="truncate">{entry.name}</span>
                    <span className="shrink-0 text-muted-foreground max-lg:hidden">
                        {entry.code}
                    </span>
                </span>
            ))}
            {entries.length > SHOWN && (
                <span className="px-1.5 text-xs text-muted-foreground">
                    {entries.length - SHOWN} more
                </span>
            )}
        </button>
    );
}

function DayDetails({
    date,
    entries,
    holidays,
}: {
    date: string;
    entries: Entry[];
    holidays: Holiday[];
}) {
    return (
        <>
            <h3 className="font-medium">
                {formatWeekday(date)}, {formatShortDate(date)}
            </h3>
            {holidays.map(({ name, type }) => (
                <p key={name} className="mt-1 text-sm text-muted-foreground">
                    {name}, {type}
                </p>
            ))}
            {entries.length === 0 ? (
                holidays.length === 0 && (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Nobody is on leave.
                    </p>
                )
            ) : (
                <ul className="mt-2 divide-y text-sm">
                    {entries.map((entry, index) => (
                        <li key={`${entry.id}-${index}`} className="py-2">
                            <Link
                                href={show(entry.id)}
                                className="font-medium underline-offset-4 hover:underline"
                            >
                                {entry.name}
                            </Link>
                            <p className="text-muted-foreground">
                                {entry.type}
                                {entry.half_day &&
                                    `, ${entry.half_day.toLowerCase()}`}
                                {entry.is_pending && ', waiting for approval'}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

LeaveCalendar.layout = {
    breadcrumbs: [{ title: 'Leave Calendar', href: calendar() }],
};
