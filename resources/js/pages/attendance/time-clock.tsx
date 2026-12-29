import { Head, Link, router } from '@inertiajs/react';
import ClockPunchController from '@/actions/App/Http/Controllers/Attendance/ClockPunchController';
import { PeriodPicker } from '@/components/attendance/period-picker';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import { formatShortDate, formatTime } from '@/lib/dates';
import { formatNumber } from '@/lib/format';
import { index } from '@/routes/attendance/time-clock';
import { edit as settings } from '@/routes/company/time-clock';
import { show as employeePage } from '@/routes/employees';
import type {
    ListFilters,
    Paginated,
    ReportCutoff,
    ReportPeriod,
    SelectOption,
} from '@/types';

type Row = {
    id: number;
    employee_id: number | null;
    name: string;
    employee_number: string | null;
    action: 'in' | 'out';
    action_label: string;
    date: string;
    time: string;
    /** The day it counts for, which differs on a night shift. */
    work_date: string;
    place: string;
    is_inside: boolean;
    site: string | null;
    distance_m: number | null;
    accuracy_m: number | null;
    latitude: number | null;
    longitude: number | null;
    ip_address: string | null;
    note: string | null;
    is_flagged: boolean;
    reviewed: { on: string; by: string | null } | null;
};

type Props = {
    /** False until the migration has been run. */
    isReady: boolean;
    isOn: boolean;
    punches: Paginated<Row>;
    period: ReportPeriod;
    periods: ReportCutoff[];
    employees: SelectOption[];
    filters: ListFilters;
};

const metres = (value: number): string =>
    value < 1000
        ? `${formatNumber(value)} m`
        : `${(value / 1000).toFixed(1)} km`;

const mapUrl = (latitude: number, longitude: number): string =>
    `https://www.openstreetmap.org/?mlat=${latitude}&mlon=${longitude}#map=18/${latitude}/${longitude}`;

const muted = 'block font-normal text-muted-foreground';

const columns: Column<Row>[] = [
    {
        key: 'name',
        header: 'Employee',
        className: 'md:min-w-44',
        cell: ({ employee_id, name, employee_number }) => (
            <>
                {employee_id === null ? (
                    name
                ) : (
                    <Link
                        href={employeePage(employee_id)}
                        className="underline-offset-4 hover:underline"
                    >
                        {name}
                    </Link>
                )}
                <span className={muted}>{employee_number}</span>
            </>
        ),
    },
    {
        key: 'time',
        header: 'Time',
        className: 'md:whitespace-nowrap',
        cell: ({ action_label, date, time, work_date }) => (
            <span>
                {action_label}, {formatTime(time)}
                <span className={muted}>
                    {formatShortDate(date)}
                    {work_date !== date &&
                        `, for ${formatShortDate(work_date)}`}
                </span>
            </span>
        ),
    },
    {
        key: 'place',
        header: 'Place',
        className: 'md:min-w-52',
        cell: ({
            place,
            is_inside,
            site,
            distance_m,
            accuracy_m,
            latitude,
            longitude,
        }) => (
            <span>
                <span className={is_inside ? undefined : 'text-gold-ink'}>
                    {place}
                </span>
                {latitude !== null && longitude !== null && (
                    <span className={muted}>
                        {distance_m !== null &&
                            `${metres(distance_m)} from ${site}, `}
                        {accuracy_m !== null &&
                            `accurate to ${metres(accuracy_m)}. `}
                        <a
                            href={mapUrl(latitude, longitude)}
                            target="_blank"
                            rel="noreferrer"
                            className="text-foreground underline underline-offset-4"
                        >
                            Map
                        </a>
                    </span>
                )}
            </span>
        ),
    },
    {
        key: 'ip',
        header: 'IP address',
        hideOnPhone: true,
        cell: ({ ip_address }) => ip_address,
    },
    {
        key: 'review',
        header: 'Attendance',
        className: 'md:min-w-48',
        cell: ({ note, reviewed }) => (
            <span>
                {note ?? 'Recorded'}
                {reviewed && (
                    <span className={muted}>
                        Reviewed {formatShortDate(reviewed.on)}
                        {reviewed.by && ` by ${reviewed.by}`}
                    </span>
                )}
            </span>
        ),
    },
];

export default function TimeClockLog({
    isReady,
    isOn,
    punches,
    period,
    periods,
    employees,
    filters,
}: Props) {
    const list = useListState(filters, ['from', 'to']);

    return (
        <>
            <Head title="Time Clock Log" />
            <Page
                title="Time Clock Log"
                description="Every time in and time out from the employee portal. Entries can’t be edited. Correct a day in Daily Attendance."
                actions={
                    <Button variant="outline" asChild>
                        <Link href={settings()}>Settings</Link>
                    </Button>
                }
            >
                {isReady ? (
                    <>
                        <PeriodPicker
                            key={`${period.start}${period.end}`}
                            period={period}
                            cutoffs={periods}
                            label="Period"
                        />
                        <RecordList
                            label="entries"
                            list={list}
                            records={punches}
                            columns={columns}
                            searchLabel="Search name or employee ID"
                            filters={[
                                {
                                    key: 'employee',
                                    label: 'Employee',
                                    allLabel: 'All employees',
                                    options: employees,
                                },
                                {
                                    key: 'show',
                                    label: 'Show',
                                    allLabel: 'All entries',
                                    options: [
                                        {
                                            value: 'review',
                                            label: 'To review',
                                        },
                                        {
                                            value: 'flagged',
                                            label: 'Flagged',
                                        },
                                    ],
                                },
                            ]}
                            empty={
                                isOn ? (
                                    <EmptyState title="Nobody timed in during this period">
                                        Entries appear here as employees time in
                                        and out from the portal.
                                    </EmptyState>
                                ) : (
                                    <EmptyState
                                        title="The time clock is off"
                                        actions={
                                            <Button asChild>
                                                <Link href={settings()}>
                                                    Set up the time clock
                                                </Link>
                                            </Button>
                                        }
                                    >
                                        Turn it on to let employees time in from
                                        their phones.
                                    </EmptyState>
                                )
                            }
                            actions={(row) =>
                                row.is_flagged && <ReviewButton row={row} />
                            }
                        />
                    </>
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

function ReviewButton({ row }: { row: Row }) {
    const what = `${row.action_label.toLowerCase()} of ${row.name}`;

    return (
        <Button
            type="button"
            variant={row.reviewed ? 'ghost' : 'outline'}
            size="sm"
            aria-label={
                row.reviewed
                    ? `Take back the review of the ${what}`
                    : `Mark the ${what} as reviewed`
            }
            onClick={() =>
                router.patch(
                    ClockPunchController.review.url(row.id),
                    { reviewed: row.reviewed === null },
                    { preserveScroll: true, preserveState: true },
                )
            }
        >
            {row.reviewed ? 'Undo' : 'Mark as reviewed'}
        </Button>
    );
}

TimeClockLog.layout = {
    breadcrumbs: [{ title: 'Time Clock Log', href: index() }],
};
