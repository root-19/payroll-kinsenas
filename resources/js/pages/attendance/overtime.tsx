import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { dayNotes, shiftTimes } from '@/components/attendance/schedule-text';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useListState } from '@/hooks/use-list-state';
import {
    formatMinutes,
    formatShortDate,
    formatTime,
    formatWeekday,
} from '@/lib/dates';
import { show as dailyPage } from '@/routes/attendance/daily';
import { index, update } from '@/routes/attendance/overtime';
import type {
    ListFilters,
    OvertimeStatus,
    Paginated,
    SelectOption,
} from '@/types';

type Overtime = {
    id: number;
    employee_id: number;
    name: string;
    department: string | null;
    work_date: string;
    time_in: string | null;
    time_out: string | null;
    shift_name: string | null;
    shift_starts_at: string | null;
    shift_ends_at: string | null;
    is_rest_day: boolean;
    holiday_name: string | null;
    overtime_minutes: number;
    remarks: string | null;
    status: OvertimeStatus;
    status_label: string;
};

type Props = {
    overtime: Paginated<Overtime>;
    hasOvertime: boolean;
    departments: { id: number; name: string }[];
    statuses: SelectOption[];
    filters: ListFilters;
};

export default function OvertimePage({
    overtime,
    hasOvertime,
    departments,
    statuses,
    filters,
}: Props) {
    const list = useListState(filters);
    const [selected, setSelected] = useState<number[]>([]);
    const [processing, setProcessing] = useState(false);

    // Rows leave the page after a decision or a new search.
    const picked = overtime.data.filter(({ id }) => selected.includes(id));

    const decide = (decision: OvertimeStatus, ids: number[]) =>
        router.patch(
            update.url(),
            { decision, ids },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setSelected([]),
            },
        );

    const columns: Column<Overtime>[] = [
        {
            key: 'name',
            header: 'Name',
            cell: ({ id, name, department }) => (
                <div className="flex items-center gap-3">
                    <Checkbox
                        aria-label={`Select ${name}`}
                        checked={selected.includes(id)}
                        onCheckedChange={(checked) =>
                            setSelected((current) =>
                                checked === true
                                    ? [...current, id]
                                    : current.filter((item) => item !== id),
                            )
                        }
                    />
                    <span>
                        {name}
                        {department && (
                            <span className="block font-normal text-muted-foreground">
                                {department}
                            </span>
                        )}
                    </span>
                </div>
            ),
        },
        {
            key: 'date',
            header: 'Date',
            sort: 'work_date',
            cell: ({ work_date }) => (
                <Link
                    href={dailyPage({ query: { date: work_date } })}
                    className="whitespace-nowrap underline-offset-4 hover:underline"
                >
                    {formatShortDate(work_date)}
                    <span className="block text-muted-foreground">
                        {formatWeekday(work_date)}
                    </span>
                </Link>
            ),
        },
        {
            key: 'shift',
            header: 'Shift',
            cell: (row) => {
                const notes = dayNotes({
                    shift: null,
                    is_rest_day: row.is_rest_day,
                    is_day_off: false,
                    holiday: null,
                    leave: null,
                    is_half_day_leave: false,
                });

                return (
                    <span>
                        {row.shift_starts_at && row.shift_ends_at
                            ? shiftTimes({
                                  starts_at: row.shift_starts_at,
                                  ends_at: row.shift_ends_at,
                              })
                            : 'No shift'}
                        {(notes || row.holiday_name) && (
                            <span className="block text-muted-foreground">
                                {[notes, row.holiday_name]
                                    .filter(Boolean)
                                    .join(', ')}
                            </span>
                        )}
                    </span>
                );
            },
        },
        {
            key: 'times',
            header: 'Time in and out',
            cell: ({ time_in, time_out }) =>
                time_in &&
                time_out &&
                `${formatTime(time_in)} to ${formatTime(time_out)}`,
            className: 'tabular-nums',
        },
        {
            key: 'overtime',
            header: 'Overtime',
            sort: 'overtime_minutes',
            align: 'right',
            cell: ({ overtime_minutes }) => formatMinutes(overtime_minutes),
        },
        {
            key: 'remarks',
            header: 'Remarks',
            cell: ({ remarks }) => remarks,
            hideOnPhone: true,
        },
        {
            key: 'status',
            header: 'Status',
            cell: ({ status, status_label }) =>
                status === 'pending' ? (
                    <span className="text-gold-ink">{status_label}</span>
                ) : (
                    status_label
                ),
        },
        {
            key: 'decision',
            header: 'Decision',
            cell: ({ id, name, status }) => (
                <div className="flex flex-wrap justify-end gap-1.5 md:justify-start">
                    {status !== 'approved' && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={processing}
                            aria-label={`Approve overtime of ${name}`}
                            onClick={() => decide('approved', [id])}
                        >
                            Approve
                        </Button>
                    )}
                    {status !== 'declined' && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            disabled={processing}
                            aria-label={`Decline overtime of ${name}`}
                            onClick={() => decide('declined', [id])}
                        >
                            Decline
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Overtime" />
            <Page
                title="Overtime"
                description="Found from the time out in Daily Attendance. Only approved overtime is added to the reports."
            >
                {overtime.data.length > 0 && (
                    <div className="flex min-h-9 flex-wrap items-center gap-2">
                        <Checkbox
                            id="select-page"
                            checked={picked.length === overtime.data.length}
                            onCheckedChange={(checked) =>
                                setSelected(
                                    checked === true
                                        ? overtime.data.map(({ id }) => id)
                                        : [],
                                )
                            }
                        />
                        <Label htmlFor="select-page" className="mr-2">
                            {picked.length > 0
                                ? `${picked.length} selected`
                                : 'Select all on this page'}
                        </Label>
                        {picked.length > 0 && (
                            <>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={processing}
                                    onClick={() =>
                                        decide(
                                            'approved',
                                            picked.map(({ id }) => id),
                                        )
                                    }
                                >
                                    Approve selected
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() =>
                                        decide(
                                            'declined',
                                            picked.map(({ id }) => id),
                                        )
                                    }
                                >
                                    Decline selected
                                </Button>
                            </>
                        )}
                    </div>
                )}
                <RecordList
                    label="overtime"
                    list={list}
                    records={overtime}
                    columns={columns}
                    isEmpty={!hasOvertime}
                    searchLabel="Search name or employee ID"
                    filters={
                        hasOvertime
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
                                  {
                                      key: 'status',
                                      label: 'Status',
                                      options: [
                                          ...statuses,
                                          { value: 'any', label: 'Any status' },
                                      ],
                                  },
                              ]
                            : []
                    }
                    empty={
                        <EmptyState
                            title="No overtime yet"
                            actions={
                                <Button asChild variant="outline">
                                    <Link href={dailyPage()}>
                                        Open Daily Attendance
                                    </Link>
                                </Button>
                            }
                        >
                            When a saved time out is after the end of the shift,
                            the extra time waits here for your approval.
                        </EmptyState>
                    }
                />
            </Page>
        </>
    );
}

OvertimePage.layout = {
    breadcrumbs: [{ title: 'Overtime', href: index() }],
};
