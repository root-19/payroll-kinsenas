import { Head, Link } from '@inertiajs/react';
import {
    holidayMinutes,
    leaveDays,
    minutes,
} from '@/components/attendance/amounts';
import { PeriodPicker } from '@/components/attendance/period-picker';
import { ScheduleText } from '@/components/attendance/schedule-text';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import {
    formatMinutes,
    formatShortDate,
    formatTime,
    formatWeekday,
} from '@/lib/dates';
import { show as dailyPage } from '@/routes/attendance/daily';
import { index } from '@/routes/attendance/reports';
import { show as profile } from '@/routes/employees';
import type {
    AttendanceTotals,
    DaySchedule,
    OvertimeStatus,
    ReportCutoff,
    ReportPeriod,
} from '@/types';

type Day = {
    id: number;
    date: string;
    schedule: DaySchedule;
    record: {
        status: string;
        status_label: string;
        time_in: string | null;
        break_out: string | null;
        break_in: string | null;
        time_out: string | null;
        remarks: string | null;
        worked_minutes: number;
        late_minutes: number;
        undertime_minutes: number;
        overtime_minutes: number;
        overtime_status: OvertimeStatus | null;
        is_incomplete: boolean;
    } | null;
};

type Props = {
    employee: {
        id: number;
        employee_number: string;
        name: string;
        department: string | null;
        position: string | null;
    };
    totals: AttendanceTotals;
    days: Day[];
    period: ReportPeriod;
    cutoffs: ReportCutoff[];
};

const time = (value: string | null | undefined) =>
    value ? formatTime(value) : null;

const columns: Column<Day>[] = [
    {
        key: 'date',
        header: 'Date',
        cell: ({ date }) => (
            <Link
                href={dailyPage({ query: { date } })}
                className="rounded whitespace-nowrap outline-none hover:underline hover:underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring"
            >
                {formatShortDate(date)}
                <span className="block font-normal text-muted-foreground">
                    {formatWeekday(date)}
                </span>
            </Link>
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
                    {record.remarks && (
                        <span className="block text-muted-foreground">
                            {record.remarks}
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

export default function EmployeeAttendance({
    employee,
    totals,
    days,
    period,
    cutoffs,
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
        ['Rest day', formatMinutes(totals.rest_day)],
        ['Holiday', formatMinutes(holidayMinutes(totals))],
        ['Not recorded', totals.days_missing],
    ];

    return (
        <>
            <Head title={`Attendance of ${employee.name}`} />
            <Page
                title={employee.name}
                description={[
                    employee.employee_number,
                    employee.position,
                    employee.department,
                ]
                    .filter(Boolean)
                    .join(', ')}
                actions={
                    <Button asChild variant="outline">
                        <Link href={profile(employee.id)}>
                            Employee profile
                        </Link>
                    </Button>
                }
            >
                <PeriodPicker
                    key={`${period.start}${period.end}`}
                    period={period}
                    cutoffs={cutoffs}
                />
                <dl className="grid grid-cols-2 gap-x-6 gap-y-4 rounded-lg border bg-card px-5 py-4 text-sm sm:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-11">
                    {figures.map(([label, value]) => (
                        <div key={label}>
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="mt-0.5 font-medium tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
                {days.length > 0 ? (
                    <DataTable
                        label={`Attendance of ${employee.name}`}
                        columns={columns}
                        rows={days}
                    />
                ) : (
                    <EmptyState title="Nothing recorded in this period">
                        Workdays that still need a record are listed here once
                        this person has a shift.
                    </EmptyState>
                )}
            </Page>
        </>
    );
}

EmployeeAttendance.layout = {
    breadcrumbs: [
        { title: 'Attendance Reports', href: index() },
        { title: 'Employee', href: '#' },
    ],
};
