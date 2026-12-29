import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { LeaveStatusText } from '@/components/leave/leave-status';
import { NoLeaveTypes } from '@/components/leave/no-leave-types';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useListState } from '@/hooks/use-list-state';
import { formatLeaveDates } from '@/lib/leave';
import { approveMany, create, index, show } from '@/routes/leave/requests';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Request = {
    id: number;
    employee: string;
    department: string | null;
    type: string;
    start_date: string;
    end_date: string;
    half_day: string | null;
    days: number;
    is_paid: boolean;
    status: string;
    status_label: string;
    /** Goes past the balance, or past the days for one event. */
    over_limit: boolean;
    filed_by_employee: boolean;
};

type Props = {
    requests: Paginated<Request>;
    departments: { id: number; name: string }[];
    leaveTypes: { id: number; name: string }[];
    statuses: SelectOption[];
    filters: ListFilters;
};

const options = (items: { id: number; name: string }[]): SelectOption[] =>
    items.map(({ id, name }) => ({ value: String(id), label: name }));

export default function LeaveRequests(props: Props) {
    const { requests, departments, leaveTypes, statuses, filters } = props;
    const list = useListState(filters);
    const [selected, setSelected] = useState<number[]>([]);
    const [approving, setApproving] = useState(false);

    // Requests past a balance need a look, so they are approved one by one.
    const approvable = requests.data.filter(
        ({ status, over_limit }) => status === 'pending' && !over_limit,
    );
    const picked = approvable.filter(({ id }) => selected.includes(id));

    const columns: Column<Request>[] = [
        {
            key: 'employee',
            header: 'Employee',
            cell: ({ id, employee, status, over_limit, department }) => (
                <div className="flex items-center gap-3">
                    {approvable.length > 0 && (
                        <Checkbox
                            aria-label={`Select the request of ${employee}`}
                            className={
                                status === 'pending' ? undefined : 'invisible'
                            }
                            disabled={status !== 'pending' || over_limit}
                            checked={picked.some((item) => item.id === id)}
                            onCheckedChange={(checked) =>
                                setSelected((current) =>
                                    checked === true
                                        ? [...current, id]
                                        : current.filter((item) => item !== id),
                                )
                            }
                        />
                    )}
                    <span>
                        <Link
                            href={show(id)}
                            className="underline-offset-4 hover:underline"
                        >
                            {employee}
                        </Link>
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
            key: 'type',
            header: 'Leave',
            cell: ({ type, is_paid, filed_by_employee }) => (
                <span>
                    {type}
                    {!is_paid && (
                        <span className="block text-muted-foreground">
                            Unpaid
                        </span>
                    )}
                    {filed_by_employee && (
                        <span className="block text-muted-foreground">
                            Filed by the employee
                        </span>
                    )}
                </span>
            ),
        },
        {
            key: 'dates',
            header: 'Dates',
            sort: 'start_date',
            cell: formatLeaveDates,
        },
        {
            key: 'days',
            header: 'Days',
            sort: 'days',
            align: 'right',
            cell: ({ days }) => days,
        },
        {
            key: 'status',
            header: 'Status',
            cell: ({ status, status_label, over_limit }) => (
                <span>
                    <LeaveStatusText status={status} label={status_label} />
                    {over_limit && (
                        <span className="block text-muted-foreground">
                            Past the limit
                        </span>
                    )}
                </span>
            ),
        },
    ];

    const approve = () =>
        router.post(
            approveMany.url(),
            { ids: picked.map(({ id }) => id) },
            {
                preserveScroll: true,
                onStart: () => setApproving(true),
                onFinish: () => setApproving(false),
                onSuccess: () => setSelected([]),
            },
        );

    return (
        <>
            <Head title="Leave Requests" />
            <Page
                title="Leave Requests"
                actions={
                    leaveTypes.length > 0 && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                File leave
                            </Link>
                        </Button>
                    )
                }
            >
                {approvable.length > 0 && (
                    <div className="flex min-h-9 flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                        <Checkbox
                            id="select-page"
                            checked={picked.length === approvable.length}
                            onCheckedChange={(checked) =>
                                setSelected(
                                    checked === true
                                        ? approvable.map(({ id }) => id)
                                        : [],
                                )
                            }
                        />
                        <Label htmlFor="select-page" className="font-normal">
                            Select all pending requests within their balance
                        </Label>
                        {picked.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                disabled={approving}
                                onClick={approve}
                            >
                                {approving && <Spinner />}
                                Approve {picked.length} selected
                            </Button>
                        )}
                    </div>
                )}
                <RecordList
                    label="leave requests"
                    list={list}
                    records={requests}
                    columns={columns}
                    filters={[
                        {
                            key: 'status',
                            label: 'Status',
                            allLabel: 'Any status',
                            options: statuses,
                        },
                        {
                            key: 'type',
                            label: 'Leave type',
                            allLabel: 'All leave types',
                            options: options(leaveTypes),
                        },
                        {
                            key: 'department',
                            label: 'Department',
                            allLabel: 'All departments',
                            options: options(departments),
                        },
                    ]}
                    searchLabel="Search employees"
                    empty={<NoRequests hasTypes={leaveTypes.length > 0} />}
                />
            </Page>
        </>
    );
}

function NoRequests({ hasTypes }: { hasTypes: boolean }) {
    return hasTypes ? (
        <EmptyState
            title="No leave requests yet"
            actions={
                <Button asChild>
                    <Link href={create()}>File leave</Link>
                </Button>
            }
        >
            File leave for an employee, then approve or decline it here.
        </EmptyState>
    ) : (
        <NoLeaveTypes />
    );
}

LeaveRequests.layout = {
    breadcrumbs: [{ title: 'Leave Requests', href: index() }],
};
