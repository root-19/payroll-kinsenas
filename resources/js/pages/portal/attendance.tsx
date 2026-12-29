import { Head, router } from '@inertiajs/react';
import {
    holidayMinutes,
    leaveDays,
    minutes,
} from '@/components/attendance/amounts';
import {
    dayNotes,
    ScheduleText,
    shiftTimes,
} from '@/components/attendance/schedule-text';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { SelectInput } from '@/components/data/field';
import { Page } from '@/components/data/page';
import {
    formatDayMonth,
    formatMinutes,
    formatRange,
    formatShortDate,
    formatTime,
    formatWeekday,
} from '@/lib/dates';
import { attendance } from '@/routes/portal';
import type {
    AttendanceTotals,
    DaySchedule,
    OvertimeStatus,
    ReportCutoff,
} from '@/types';

type Day = {
    id: number;
    date: string;
    schedule: DaySchedule;
    record: {
        status_label: string;
        time_in: string | null;
        break_out: string | null;
        break_in: string | null;
        time_out: string | null;
        worked_minutes: number;
        late_minutes: number;
        undertime_minutes: number;
        overtime_minutes: number;
        overtime_status: OvertimeStatus | null;
        is_incomplete: boolean;
    } | null;
};

type Props = {
    today: string;
    /** The next two weeks, starting today. */
    upcoming: { date: string; schedule: DaySchedule }[];
    period: { start: string; end: string };
    cutoffs: ReportCutoff[];
    totals: AttendanceTotals;
    days: Day[];
};

const time = (value: string | null | undefined) =>
    value ? formatTime(value) : null;

const columns: Column<Day>[] = [
    {
        key: 'date',
        header: 'Date',
        cell: ({ date }) => (
            <span className="whitespace-nowrap">
                {formatShortDate(date)}
                <span className="block font-normal text-muted-foreground">
                    {formatWeekday(date)}
                </span>
            </span>
        ),
    },
    {
        key: 'shift',
        header: 'Shift',
        cell: ({ schedule }) => <ScheduleText schedule={schedule} />,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ record }) =>
            record ? (
                <span>
                    {record.status_label}
                    {record.is_incomplete && (
                        <span className="block text-gold-ink">
                            {record.time_in ? 'No time out' : 'No time in'}
                        </span>
                    )}
                </span>
            ) : (
                <span className="text-gold-ink">Not recorded</span>
            ),
    },
    {
        key: 'in',
        header: 'Time in',
        cell: ({ record }) => time(record?.time_in),
        className: 'whitespace-nowrap tabular-nums',
    },
    {
        key: 'break',
        header: 'Break',
        cell: ({ record }) =>
            record?.break_out &&
            record.break_in &&
            `${formatTime(record.break_out)} to ${formatTime(record.break_in)}`,
        className: 'tabular-nums',
        hideOnPhone: true,
    },
    {
        key: 'out',
        header: 'Time out',
        cell: ({ record }) => time(record?.time_out),
        className: 'whitespace-nowrap tabular-nums',
    },
    {
        key: 'worked',
        header: 'Worked',
        align: 'right',
        cell: ({ record }) => record && minutes(record.worked_minutes),
    },
    {
        key: 'late',
        header: 'Late',
        align: 'right',
        cell: ({ record }) => record && minutes(record.late_minutes),
    },
    {
        key: 'undertime',
        header: 'Undertime',
        align: 'right',
        cell: ({ record }) => record && minutes(record.undertime_minutes),
    },
    {
        key: 'overtime',
        header: 'Overtime',
        align: 'right',
        cell: ({ record }) =>
            record && (
                <span>
                    {minutes(record.overtime_minutes)}
                    {record.overtime_status && (
                        <span className="block text-muted-foreground">
                            {record.overtime_status}
                        </span>
                    )}
                </span>
            ),
    },
];

export default function PortalAttendance({
    today,
    upcoming,
    period,
    cutoffs,
    totals,
    days,
}: Props) {
    const figures: [string, string | number][] = [
        ['Present', totals.days_present],
        ['Absent', totals.days_absent],
        ['On leave', leaveDays(totals)],
        ['Late', formatMinutes(totals.late)],
        ['Undertime', formatMinutes(totals.undertime)],
        ['Worked', formatMinutes(totals.worked)],
        ['Approved overtime', formatMinutes(totals.overtime)],
        ['Pending overtime', formatMinutes(totals.overtime_pending)],
        ['Holiday', formatMinutes(holidayMinutes(totals))],
    ];

    return (
        <>
            <Head title="Attendance" />
            <Page
                title="Attendance"
                description="If something is wrong or missing, ask your HR contact to correct it."
            >
                <UpcomingShifts today={today} days={upcoming} />
                <h2 className="mt-2 font-semibold">Recorded attendance</h2>
                {cutoffs.length > 0 ? (
                    <SelectInput
                        aria-label="Cut-off"
                        className="sm:w-72"
                        value={period.start}
                        onValueChange={(from) =>
                            router.get(
                                attendance.url({ query: { from } }),
                                {},
                                { preserveScroll: true, replace: true },
                            )
                        }
                        options={cutoffs.map(({ start, end }, index) => ({
                            value: start,
                            label: `${formatRange(start, end)}${index === 0 ? ' (current)' : ''}`,
                        }))}
                    />
                ) : (
                    <p className="text-sm">
                        {formatRange(period.start, period.end)}
                    </p>
                )}
                {days.length > 0 ? (
                    <>
                        <dl className="grid grid-cols-2 gap-x-6 gap-y-4 rounded-lg border bg-card px-5 py-4 text-sm sm:grid-cols-3 xl:grid-cols-9">
                            {figures.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="mt-0.5 font-medium tabular-nums">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <DataTable
                            label="Attendance by day"
                            columns={columns}
                            rows={days}
                        />
                    </>
                ) : (
                    <EmptyState title="Nothing recorded in this cut-off" />
                )}
            </Page>
        </>
    );
}

function UpcomingShifts({
    today,
    days,
}: {
    today: string;
    days: Props['upcoming'];
}) {
    // Without a shift, every day would say the same.
    const isPlanned = days.some(({ schedule }) => schedule.shift);

    return (
        <section className="grid gap-3" aria-labelledby="upcoming">
            <h2 id="upcoming" className="font-semibold">
                Your next two weeks
            </h2>
            {isPlanned ? (
                <ol className="grid overflow-hidden rounded-lg border bg-card text-sm sm:grid-cols-2 lg:grid-cols-7">
                    {days.map(({ date, schedule }) => (
                        <li
                            key={date}
                            className="-mt-px -ml-px flex gap-4 border-t border-l px-4 py-2.5 lg:block lg:min-h-24 lg:px-3"
                        >
                            <p className="w-28 shrink-0 lg:w-auto">
                                <span
                                    className={
                                        date === today
                                            ? 'font-medium text-gold-ink'
                                            : 'font-medium'
                                    }
                                >
                                    {date === today
                                        ? 'Today'
                                        : formatWeekday(date)}
                                </span>
                                <span className="block text-muted-foreground">
                                    {formatDayMonth(date)}
                                </span>
                            </p>
                            <Upcoming schedule={schedule} />
                        </li>
                    ))}
                </ol>
            ) : (
                <p className="text-sm text-muted-foreground">
                    No shifts are planned yet. They show here once your employer
                    assigns them.
                </p>
            )}
        </section>
    );
}

function Upcoming({ schedule }: { schedule: DaySchedule }) {
    const isOff =
        !schedule.shift ||
        schedule.is_rest_day ||
        (schedule.leave !== null && !schedule.is_half_day_leave);

    return (
        <div className="min-w-0 lg:mt-1">
            {!isOff && schedule.shift && (
                <p>
                    {schedule.shift.name}
                    <span className="block">{shiftTimes(schedule.shift)}</span>
                </p>
            )}
            {!schedule.shift && (
                <p className="text-muted-foreground">No shift</p>
            )}
            <p className="text-muted-foreground">{dayNotes(schedule)}</p>
        </div>
    );
}
