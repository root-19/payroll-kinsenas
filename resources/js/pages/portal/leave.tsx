import { Head, Link } from '@inertiajs/react';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { LeaveStatusText } from '@/components/leave/leave-status';
import type { NamedBalance } from '@/components/portal/leave-balances';
import { LeaveBalances } from '@/components/portal/leave-balances';
import { Pager } from '@/components/portal/pager';
import { Button } from '@/components/ui/button';
import { formatLeaveDates } from '@/lib/leave';
import { create, index, show } from '@/routes/portal/leave';
import type { Paginated } from '@/types';

export type LeaveRow = {
    id: number;
    type: string;
    start_date: string;
    end_date: string;
    half_day: string | null;
    days: number;
    is_paid: boolean;
    status: string;
    status_label: string;
    can_cancel: boolean;
};

type Props = {
    year: number;
    balances: NamedBalance[];
    requests: Paginated<LeaveRow>;
};

const columns: Column<LeaveRow>[] = [
    {
        key: 'dates',
        header: 'Dates',
        cell: (request) => (
            <Link
                href={show(request.id)}
                className="rounded underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
            >
                {formatLeaveDates(request)}
            </Link>
        ),
    },
    { key: 'type', header: 'Leave type', cell: ({ type }) => type },
    {
        key: 'days',
        header: 'Days',
        align: 'right',
        cell: ({ days }) => days,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ status, status_label }) => (
            <LeaveStatusText status={status} label={status_label} />
        ),
    },
];

export default function PortalLeave({ year, balances, requests }: Props) {
    return (
        <>
            <Head title="Leave" />
            <Page
                title="Leave"
                actions={
                    <Button asChild>
                        <Link href={create()}>File leave</Link>
                    </Button>
                }
            >
                <div className="grid items-start gap-5 xl:grid-cols-[26rem_minmax(0,1fr)]">
                    <section
                        aria-labelledby="balances"
                        className="rounded-lg border bg-card px-5 pt-4 pb-1"
                    >
                        <h2 id="balances" className="font-medium">
                            Balance for {year}
                        </h2>
                        {balances.length > 0 ? (
                            <LeaveBalances balances={balances} />
                        ) : (
                            <p className="py-3 text-sm text-muted-foreground">
                                Your company has not set up leave balances yet.
                            </p>
                        )}
                    </section>
                    <section
                        aria-labelledby="requests"
                        className="grid min-w-0 gap-3"
                    >
                        <h2 id="requests" className="sr-only">
                            My requests
                        </h2>
                        {requests.total > 0 ? (
                            <DataTable
                                label="My leave requests"
                                columns={columns}
                                rows={requests.data}
                            />
                        ) : (
                            <EmptyState title="No leave requests yet" />
                        )}
                        <Pager
                            page={requests.current_page}
                            lastPage={requests.last_page}
                            href={(page) => index({ query: { page } })}
                        />
                    </section>
                </div>
            </Page>
        </>
    );
}
