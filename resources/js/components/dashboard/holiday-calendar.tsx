import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    formatDate,
    formatMonthYear,
    formatShortDate,
    relativeDay,
} from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index as holidaysIndex } from '@/routes/company/holidays';
import { Card, textLink } from './card';
import type { Holiday } from './types';

const LISTED = 5;
const weekdays = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
];

/** Each type has its own shape, so the marks do not depend on colour. */
const marks: Record<Holiday['type'], string> = {
    regular: 'bg-foreground font-semibold text-background',
    special_non_working: 'border-2 border-foreground font-semibold',
    special_working: 'border border-dashed border-foreground/70',
};

const key = [
    { label: 'Regular', mark: marks.regular },
    { label: 'Special non-working', mark: marks.special_non_working },
    { label: 'Special working', mark: marks.special_working },
];

const addMonths = (month: string, count: number): string => {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + count, 1))
        .toISOString()
        .slice(0, 7);
};

/** Six weeks from Sunday, so that the card keeps its height. */
const weeksOf = (month: string): (string | null)[][] => {
    const first = new Date(`${month}-01T00:00:00Z`);
    const length = new Date(
        Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0),
    ).getUTCDate();

    return Array.from({ length: 6 }, (_, week) =>
        Array.from({ length: 7 }, (_, weekday) => {
            const day = week * 7 + weekday - first.getUTCDay() + 1;

            return day < 1 || day > length
                ? null
                : `${month}-${String(day).padStart(2, '0')}`;
        }),
    );
};

export function HolidayCalendar({
    today,
    holidays,
    paydays,
    hasCompany,
    className,
}: {
    today: string;
    /** This year and next year, by date. */
    holidays: Holiday[];
    paydays: string[];
    hasCompany: boolean;
    className?: string;
}) {
    const thisMonth = today.slice(0, 7);
    const [month, setMonth] = useState(thisMonth);
    const year = Number(today.slice(0, 4));
    const listed =
        month === thisMonth
            ? holidays.filter(({ date }) => date >= today).slice(0, LISTED)
            : holidays.filter(({ date }) => date.startsWith(month));

    return (
        <Card
            title="Upcoming holidays"
            aside={
                hasCompany && (
                    <Link href={holidaysIndex()} className={textLink}>
                        All holidays
                    </Link>
                )
            }
            className={className}
        >
            <div className="mt-3 grid gap-x-10 gap-y-4 @3xl:grid-cols-2 @min-[87.5rem]:grid-cols-1">
                <div>
                    <div className="flex items-center justify-between">
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Previous month"
                            disabled={month <= `${year}-01`}
                            onClick={() => setMonth(addMonths(month, -1))}
                        >
                            <ChevronLeft />
                        </Button>
                        <p
                            aria-live="polite"
                            className="text-sm font-semibold tabular-nums"
                        >
                            {formatMonthYear(`${month}-01`)}
                        </p>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Next month"
                            disabled={month >= `${year + 1}-12`}
                            onClick={() => setMonth(addMonths(month, 1))}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                    <table className="mt-1 w-full table-fixed text-center text-[13px] tabular-nums">
                        <caption className="sr-only">
                            {formatMonthYear(`${month}-01`)}, with holidays and
                            paydays
                        </caption>
                        <thead className="text-xs text-muted-foreground">
                            <tr>
                                {weekdays.map((weekday) => (
                                    <th
                                        key={weekday}
                                        scope="col"
                                        className="pb-1 font-normal"
                                    >
                                        <span aria-hidden="true">
                                            {weekday.slice(0, 3)}
                                        </span>
                                        <span className="sr-only">
                                            {weekday}
                                        </span>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {weeksOf(month).map((week, index) => (
                                <tr key={index} className="h-9">
                                    {week.map((date, weekday) => (
                                        <td key={weekday} className="p-0">
                                            {date && (
                                                <Day
                                                    date={date}
                                                    isToday={date === today}
                                                    isPayday={paydays.includes(
                                                        date,
                                                    )}
                                                    holidays={holidays.filter(
                                                        (holiday) =>
                                                            holiday.date ===
                                                            date,
                                                    )}
                                                />
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted-foreground">
                        {key.map(({ label, mark }) => (
                            <li
                                key={label}
                                className="flex items-center gap-1.5"
                            >
                                <span
                                    className={cn('size-3 rounded-full', mark)}
                                />
                                {label}
                            </li>
                        ))}
                        <li className="flex items-center gap-1.5">
                            <span className="h-[3px] w-3.5 rounded-full bg-mark" />
                            Payday
                        </li>
                        <li className="flex items-center gap-1.5">
                            <span className="size-3 rounded-[4px] bg-foreground/20" />
                            Today
                        </li>
                    </ul>
                </div>

                <div className="border-t pt-1 @3xl:border-t-0 @3xl:pt-0 @min-[87.5rem]:border-t @min-[87.5rem]:pt-1">
                    {listed.length === 0 ? (
                        <p className="py-3 text-[13px] text-muted-foreground">
                            {holidays.length > 0 ? (
                                month === thisMonth ? (
                                    'No holidays left to come.'
                                ) : (
                                    `No holidays in ${formatMonthYear(`${month}-01`)}.`
                                )
                            ) : hasCompany ? (
                                <>
                                    No holidays saved yet.{' '}
                                    <Link
                                        href={holidaysIndex()}
                                        className={textLink}
                                    >
                                        Add holidays
                                    </Link>
                                </>
                            ) : (
                                'You can add holidays after you save your company profile.'
                            )}
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {listed.map(({ id, name, date, typeLabel }) => (
                                <li
                                    key={id}
                                    className="flex justify-between gap-4 py-2.5 text-[13px]"
                                >
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold wrap-anywhere">
                                            {name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {typeLabel}
                                        </p>
                                    </div>
                                    <div className="shrink-0 text-right tabular-nums">
                                        <p className="text-sm">
                                            {formatShortDate(date)}
                                        </p>
                                        {date >= today && (
                                            <p className="text-muted-foreground">
                                                {relativeDay(today, date)}
                                            </p>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </Card>
    );
}

function Day({
    date,
    isToday,
    isPayday,
    holidays,
}: {
    date: string;
    isToday: boolean;
    isPayday: boolean;
    holidays: Holiday[];
}) {
    const notes = [
        isToday && 'today',
        ...holidays.map(({ name, typeLabel }) => `${name}, ${typeLabel}`),
        isPayday && 'payday',
    ].filter(Boolean);
    const label =
        notes.length > 0 ? `${formatDate(date)}: ${notes.join('; ')}` : null;

    return (
        <span
            title={label ?? undefined}
            className={cn(
                'relative mx-auto grid size-8 place-items-center rounded-lg',
                isToday && 'bg-foreground/20 font-semibold',
            )}
        >
            <span
                aria-hidden={label !== null}
                className={cn(
                    'grid size-6 place-items-center rounded-full',
                    holidays[0] && marks[holidays[0].type],
                )}
            >
                {Number(date.slice(8))}
            </span>
            {isPayday && (
                <span className="absolute -bottom-0.5 h-[3px] w-4 rounded-full bg-mark" />
            )}
            {label && <span className="sr-only">{label}</span>}
        </span>
    );
}
