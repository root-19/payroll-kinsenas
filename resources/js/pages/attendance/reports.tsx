import { Head, Link } from '@inertiajs/react';
import {
    count,
    holidayMinutes,
    leaveDays,
    minutes,
} from '@/components/attendance/amounts';
import { AttendanceRules } from '@/components/attendance/attendance-rules';
import { PeriodPicker } from '@/components/attendance/period-picker';
import { ReportExportDialog } from '@/components/attendance/report-export-dialog';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import { formatMinutes } from '@/lib/dates';
import { index, show } from '@/routes/attendance/reports';
import { create as addEmployee } from '@/routes/employees';
import type {
    AttendanceTotals,
    ListFilters,
    Paginated,
    ReportCutoff,
    ReportPeriod,
} from '@/types';

type Row = {
    id: number;
    employee_number: string;
    name: string;
    photo_url: string | null;
    department: string | null;
    totals: AttendanceTotals;
};

type Props = {
    employees: Paginated<Row>;
    hasEmployees: boolean;
    departments: { id: number; name: string }[];
    period: ReportPeriod;
    cutoffs: ReportCutoff[];
    filters: ListFilters;
};

const columnsFor = (period: ReportPeriod): Column<Row>[] => [
    {
        key: 'name',
        header: 'Name',
        sort: 'last_name',
        cell: ({ id, name, photo_url, employee_number }) => (
            <Link
                href={show(id, {
                    query: { from: period.start, to: period.end },
                })}
                className="flex items-center gap-3 rounded outline-none hover:underline hover:underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring"
            >
                <EmployeePhoto name={name} url={photo_url} />
                <span>
                    {name}
                    <span className="block font-normal text-muted-foreground">
                        {employee_number}
                    </span>
                </span>
            </Link>
        ),
    },
    {
        key: 'present',
        header: 'Present',
        align: 'right',
        cell: ({ totals }) => count(totals.days_present),
    },
    {
        key: 'absent',
        header: 'Absent',
        align: 'right',
        cell: ({ totals }) => count(totals.days_absent),
    },
    {
        key: 'leave',
        header: 'On leave',
        align: 'right',
        cell: ({ totals }) => count(leaveDays(totals)),
    },
    {
        key: 'late',
        header: 'Late',
        align: 'right',
        cell: ({ totals }) => minutes(totals.late),
    },
    {
        key: 'undertime',
        header: 'Undertime',
        align: 'right',
        cell: ({ totals }) => minutes(totals.undertime),
    },
    {
        key: 'overtime',
        header: 'Approved overtime',
        align: 'right',
        cell: ({ totals }) => (
            <span>
                {minutes(totals.overtime)}
                {totals.overtime_pending > 0 && (
                    <span className="block text-gold-ink">
                        {formatMinutes(totals.overtime_pending)} pending
                    </span>
                )}
            </span>
        ),
    },
    {
        key: 'rest',
        header: 'Rest day',
        align: 'right',
        cell: ({ totals }) => minutes(totals.rest_day),
    },
    {
        key: 'holiday',
        header: 'Holiday',
        align: 'right',
        cell: ({ totals }) => minutes(holidayMinutes(totals)),
    },
    {
        key: 'missing',
        header: 'To complete',
        align: 'right',
        cell: ({ totals }) => {
            const days = totals.days_missing + totals.days_incomplete;

            return days === 0 ? (
                count(0)
            ) : (
                <span className="text-gold-ink">
                    {days} {days === 1 ? 'day' : 'days'}
                </span>
            );
        },
    },
];

export default function AttendanceReports({
    employees,
    hasEmployees,
    departments,
    period,
    cutoffs,
    filters,
}: Props) {
    const list = useListState(filters, ['from', 'to']);

    return (
        <>
            <Head title="Attendance Reports" />
            <Page
                title="Attendance Reports"
                description="Rest day and Holiday show the regular hours worked on those days, up to 8 a day. “To complete” counts past workdays that are not recorded or are missing a time in or out."
                actions={
                    hasEmployees && (
                        <ReportExportDialog
                            total={employees.total}
                            period={period}
                            filters={filters}
                        />
                    )
                }
            >
                {hasEmployees && (
                    <PeriodPicker
                        key={`${period.start}${period.end}`}
                        period={period}
                        cutoffs={cutoffs}
                    />
                )}
                <RecordList
                    label="employees"
                    list={list}
                    records={employees}
                    columns={columnsFor(period)}
                    isEmpty={!hasEmployees}
                    searchLabel="Search name or employee ID"
                    filters={
                        hasEmployees
                            ? [
                                  {
                                      key: 'department',
                                      label: 'Department',
                                      allLabel: 'All departments',
                                      options: departments.map((item) => ({
                                          value: String(item.id),
                                          label: item.name,
                                      })),
                                  },
                              ]
                            : []
                    }
                    empty={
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
                            Totals appear here once attendance is recorded.
                        </EmptyState>
                    }
                />
                <AttendanceRules />
            </Page>
        </>
    );
}

AttendanceReports.layout = {
    breadcrumbs: [{ title: 'Attendance Reports', href: index() }],
};
