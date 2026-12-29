import { Head, Link } from '@inertiajs/react';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { NoLeaveTypes } from '@/components/leave/no-leave-types';
import { Note } from '@/components/leave/note';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import type { Balance } from '@/lib/leave';
import { create as addEmployee } from '@/routes/employees';
import { closeYear, index, setUp, show } from '@/routes/leave/balances';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Employee = {
    id: number;
    name: string;
    employee_number: string;
    department: string | null;
};

type Props = {
    employees: Paginated<Employee>;
    /** By employee and leave type ID. */
    balances: Record<number, Record<number, Balance> | undefined>;
    leaveTypes: { id: number; name: string; code: string }[];
    hasEmployees: boolean;
    /** People with days to review for the year. */
    readyCount: number;
    isClosed: boolean;
    canCloseLastYear: boolean;
    departments: { id: number; name: string }[];
    years: SelectOption[];
    filters: ListFilters;
};

export default function LeaveBalances(props: Props) {
    const { employees, balances, leaveTypes, departments, years, filters } =
        props;
    const list = useListState(filters, ['year']);
    const year = filters.year ?? '';
    const query = { query: { year } };

    const columns: Column<Employee>[] = [
        {
            key: 'name',
            header: 'Employee',
            sort: 'last_name',
            cell: ({ id, name, employee_number }) => (
                <>
                    <Link
                        href={show(id, query)}
                        className="underline-offset-4 hover:underline"
                    >
                        {name}
                    </Link>
                    <span className="block font-normal text-muted-foreground">
                        {employee_number}
                    </span>
                </>
            ),
        },
        {
            key: 'department',
            header: 'Department',
            hideOnPhone: true,
            cell: ({ department }) => department,
        },
        ...leaveTypes.map((type): Column<Employee> => ({
            key: String(type.id),
            header: type.name,
            align: 'right',
            cell: ({ id }) => <Available balance={balances[id]?.[type.id]} />,
        })),
    ];

    return (
        <>
            <Head title="Leave Balances" />
            <Page
                title="Leave Balances"
                description="Days left in the year. Days in requests that wait for approval are already taken off."
                actions={
                    props.hasEmployees &&
                    leaveTypes.length > 0 && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={closeYear()}>Close leave year</Link>
                            </Button>
                            {!props.isClosed && (
                                <Button asChild>
                                    <Link href={setUp(query)}>
                                        Set up balances
                                    </Link>
                                </Button>
                            )}
                        </>
                    )
                }
            >
                {props.readyCount > 0 && !props.isClosed && (
                    <Note>
                        {props.readyCount === 1
                            ? '1 employee has leave days'
                            : `${props.readyCount} employees have leave days`}{' '}
                        for {year} that you have not reviewed yet.{' '}
                        <Link
                            href={setUp(query)}
                            className="underline underline-offset-4"
                        >
                            Review
                        </Link>
                    </Note>
                )}
                {props.canCloseLastYear && (
                    <Note>
                        Last year is over and still open.{' '}
                        <Link
                            href={closeYear()}
                            className="underline underline-offset-4"
                        >
                            Decide what happens to unused days
                        </Link>
                    </Note>
                )}
                {props.isClosed && (
                    <p className="text-sm text-muted-foreground">
                        Leave for {year} is closed.{' '}
                        <Link
                            href={closeYear(query)}
                            className="underline underline-offset-4 hover:text-foreground"
                        >
                            See the result
                        </Link>
                    </p>
                )}
                {leaveTypes.length === 0 ? (
                    <NoLeaveTypes />
                ) : (
                    <RecordList
                        label="employees"
                        list={list}
                        records={employees}
                        columns={columns}
                        filters={[
                            { key: 'year', label: 'Year', options: years },
                            {
                                key: 'department',
                                label: 'Department',
                                allLabel: 'All departments',
                                options: departments.map(({ id, name }) => ({
                                    value: String(id),
                                    label: name,
                                })),
                            },
                        ]}
                        searchLabel="Search employees"
                        isEmpty={!props.hasEmployees}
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
                            />
                        }
                    />
                )}
            </Page>
        </>
    );
}

function Available({ balance }: { balance: Balance | undefined }) {
    if (!balance) {
        return <span className="text-muted-foreground">Not set up</span>;
    }

    return (
        <span>
            <span
                className={
                    balance.available < 0
                        ? 'font-medium text-destructive-foreground'
                        : 'font-medium'
                }
            >
                {balance.available}
            </span>
            {(balance.pending > 0 || !balance.is_set_up) && (
                <span className="block text-muted-foreground">
                    {balance.is_set_up
                        ? `${balance.pending} pending`
                        : 'Not set up'}
                </span>
            )}
        </span>
    );
}

LeaveBalances.layout = {
    breadcrumbs: [{ title: 'Leave Balances', href: index() }],
};
