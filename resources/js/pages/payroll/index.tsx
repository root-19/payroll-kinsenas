import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import type { RunSummary } from '@/components/payroll/run';
import { peso, RunStatus } from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import { formatRange, formatShortDate } from '@/lib/dates';
import { create, index, show } from '@/routes/payroll/runs';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Props = {
    runs: Paginated<RunSummary>;
    types: SelectOption[];
    statuses: SelectOption[];
    years: string[];
    filters: ListFilters;
};

const columns: Column<RunSummary>[] = [
    {
        key: 'period',
        header: 'Period',
        sort: 'period_start',
        cell: (run) => (
            <Link
                href={show(run.id)}
                className="underline-offset-4 hover:underline"
            >
                {run.type === 'regular'
                    ? formatRange(run.period_start, run.period_end)
                    : `13th month, ${run.period_end.slice(0, 4)}`}
            </Link>
        ),
    },
    {
        key: 'payday',
        header: 'Payday',
        sort: 'payday',
        cell: ({ payday }) => formatShortDate(payday),
    },
    {
        key: 'headcount',
        header: 'Employees',
        align: 'right',
        cell: ({ headcount }) => headcount,
    },
    {
        key: 'gross',
        header: 'Gross pay',
        sort: 'gross',
        align: 'right',
        cell: ({ gross }) => peso(gross),
    },
    {
        key: 'deductions',
        header: 'Deductions',
        align: 'right',
        cell: ({ deductions }) => peso(deductions),
    },
    {
        key: 'net',
        header: 'Net pay',
        sort: 'net',
        align: 'right',
        cell: ({ net }) => peso(net),
    },
    {
        key: 'status',
        header: 'Status',
        cell: (run) => <RunStatus run={run} />,
    },
];

export default function PayrollRuns({
    runs,
    types,
    statuses,
    years,
    filters,
}: Props) {
    const list = useListState(filters);

    return (
        <>
            <Head title="Payroll" />
            <Page
                title="Payroll"
                actions={
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            New payroll
                        </Link>
                    </Button>
                }
            >
                <RecordList
                    label="payrolls"
                    list={list}
                    records={runs}
                    columns={columns}
                    searchLabel="Search by employee name or ID"
                    filters={[
                        {
                            key: 'type',
                            label: 'Type',
                            allLabel: 'All types',
                            options: types,
                        },
                        {
                            key: 'status',
                            label: 'Status',
                            allLabel: 'Any status',
                            options: statuses,
                        },
                        {
                            key: 'year',
                            label: 'Year',
                            allLabel: 'All years',
                            options: years.map((year) => ({
                                value: year,
                                label: year,
                            })),
                        },
                    ]}
                    empty={
                        <EmptyState
                            title="No payrolls yet"
                            actions={
                                <Button asChild>
                                    <Link href={create()}>
                                        Start the first payroll
                                    </Link>
                                </Button>
                            }
                        >
                            A payroll starts as a draft worked out from
                            attendance, leave and pay rates. Nothing is final
                            until you approve it.
                        </EmptyState>
                    }
                />
            </Page>
        </>
    );
}

PayrollRuns.layout = {
    breadcrumbs: [{ title: 'Payroll', href: index() }],
};
