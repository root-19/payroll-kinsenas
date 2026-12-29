import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { shiftTimes } from '@/components/attendance/schedule-text';
import {
    restShade,
    shiftShade,
    shortShift,
    WeekGrid,
} from '@/components/attendance/week-grid';
import { EmptyState } from '@/components/data/empty-state';
import { SelectInput } from '@/components/data/field';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import { addDays, formatRange, formatTime } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index as assignments } from '@/routes/attendance/shifts';
import { create as shuffle } from '@/routes/attendance/shifts/shuffle';
import { pdf, show } from '@/routes/attendance/shifts/week';
import type { DaySchedule } from '@/types';

type Props = {
    week: string;
    today: string;
    days: string[];
    /** Names by date. An empty list when there are none. */
    holidays: Record<string, string>;
    rows: {
        id: number;
        name: string;
        position: string | null;
        /** Null on days before or after they work here. */
        cells: (DaySchedule | null)[];
    }[];
    shifts: {
        name: string;
        starts_at: string;
        ends_at: string;
        counts: number[];
    }[];
    total: number;
    page: number;
    pages: number;
    departments: { id: number; name: string }[];
    department: string | null;
};

const ALL = 'all';

export default function WeeklySchedule({
    week,
    today,
    days,
    holidays,
    rows,
    shifts,
    total,
    page,
    pages,
    departments,
    department,
}: Props) {
    const query = (changes: Record<string, string | number | undefined>) => ({
        query: { week, department: department ?? undefined, ...changes },
    });
    const go = (changes: Record<string, string | number | undefined>) =>
        router.get(show.url(query(changes)), {}, { preserveScroll: true });
    const shadeOf = (day: DaySchedule) =>
        shiftShade(shifts.findIndex(({ name }) => name === day.shift?.name));

    return (
        <>
            <Head title="Weekly schedule" />
            <Page
                title="Weekly schedule"
                description="The saved shifts and rest days of each person. Download the PDF to print it and post it at work."
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={assignments()}>Shift assignment</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={shuffle()}>Shuffle shifts</Link>
                        </Button>
                        {rows.length > 0 && (
                            <Button asChild>
                                <a href={pdf.url(query({}))}>Download PDF</a>
                            </Button>
                        )}
                    </>
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label="Previous week"
                        onClick={() => go({ week: addDays(week, -7) })}
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Button>
                    <p
                        className="min-w-44 text-center font-medium"
                        aria-live="polite"
                    >
                        {formatRange(week, days[6])}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label="Next week"
                        onClick={() => go({ week: addDays(week, 7) })}
                    >
                        <ChevronRight aria-hidden="true" />
                    </Button>
                    {!days.includes(today) && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => go({ week: today })}
                        >
                            This week
                        </Button>
                    )}
                    {departments.length > 0 && (
                        <SelectInput
                            aria-label="Department"
                            className="sm:ml-auto sm:w-60"
                            value={department ?? ALL}
                            onValueChange={(value) =>
                                go({
                                    department:
                                        value === ALL ? undefined : value,
                                })
                            }
                            options={[
                                { value: ALL, label: 'All departments' },
                                ...departments.map(({ id, name }) => ({
                                    value: String(id),
                                    label: name,
                                })),
                            ]}
                        />
                    )}
                </div>
                {rows.length > 0 ? (
                    <WeekGrid
                        label={`Schedule for ${formatRange(week, days[6])}`}
                        dates={days}
                        today={today}
                        rows={rows.map((row) => ({
                            ...row,
                            detail: row.position,
                        }))}
                        dateNote={(date) =>
                            holidays[date] && (
                                <span className="block text-xs font-normal text-gold-ink">
                                    {holidays[date]}
                                </span>
                            )
                        }
                        cell={(row, _, index) => (
                            <Day
                                day={row.cells[index]}
                                shade={
                                    row.cells[index]
                                        ? shadeOf(row.cells[index])
                                        : ''
                                }
                            />
                        )}
                        footer={shifts.map((shift) => ({
                            key: `${shift.name} ${shift.starts_at}`,
                            label: `${shortShift(shift.name)}, people`,
                            cells: shift.counts,
                        }))}
                    />
                ) : (
                    <EmptyState title="Nobody to show in this week" />
                )}
                {pages > 1 && (
                    <div className="flex items-center gap-3 text-sm">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={page === 1}
                            onClick={() => go({ page: page - 1 })}
                        >
                            Previous
                        </Button>
                        Page {page} of {pages}, {total} employees
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={page === pages}
                            onClick={() => go({ page: page + 1 })}
                        >
                            Next
                        </Button>
                    </div>
                )}
            </Page>
        </>
    );
}

function Day({ day, shade }: { day: DaySchedule | null; shade: string }) {
    if (!day) {
        return null;
    }

    const box = 'min-h-11 rounded-md border px-2 py-1 text-xs leading-snug';

    if (day.leave && !day.is_half_day_leave) {
        return <div className={cn(box, restShade)}>{day.leave}</div>;
    }

    if (!day.shift) {
        return (
            <div className={cn(box, 'border-dashed text-gold-ink')}>
                No shift
            </div>
        );
    }

    if (day.is_rest_day) {
        return <div className={cn(box, restShade)}>Rest day</div>;
    }

    return (
        <div className={cn(box, shade)} title={shiftTimes(day.shift)}>
            <span className="font-medium">{shortShift(day.shift.name)}</span>
            <span className="block whitespace-nowrap opacity-80">
                {formatTime(day.shift.starts_at)}
            </span>
            {day.leave && <span className="block">Half day: {day.leave}</span>}
        </div>
    );
}

WeeklySchedule.layout = {
    breadcrumbs: [
        { title: 'Shift Assignment', href: assignments() },
        { title: 'Weekly schedule', href: show() },
    ],
};
