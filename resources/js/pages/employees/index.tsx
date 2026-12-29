import { Head, Link } from '@inertiajs/react';
import { Plus, Upload } from 'lucide-react';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import { ExportDialog } from '@/components/employees/export-dialog';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import { formatShortDate } from '@/lib/dates';
import { create, index, show } from '@/routes/employees';
import { show as importPage } from '@/routes/employees/import';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Employee = {
    id: number;
    employee_number: string;
    name: string;
    photo_url: string | null;
    department: string | null;
    position: string | null;
    employment_status: string;
    status: string;
    status_label: string;
    date_hired: string;
};

type Props = {
    employees: Paginated<Employee>;
    hasEmployees: boolean;
    departments: { id: number; name: string }[];
    positions: { id: number; title: string; department_id: number }[];
    employmentStatuses: SelectOption[];
    statuses: SelectOption[];
    filters: ListFilters;
};

const none = <span className="text-muted-foreground">Not set</span>;

const columns: Column<Employee>[] = [
    {
        key: 'name',
        header: 'Name',
        sort: 'last_name',
        cell: ({ id, name, photo_url }) => (
            <Link
                href={show(id)}
                className="flex items-center gap-3 rounded outline-none hover:underline hover:underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring"
            >
                <EmployeePhoto name={name} url={photo_url} />
                {name}
            </Link>
        ),
    },
    {
        key: 'number',
        header: 'Employee ID',
        sort: 'employee_number',
        cell: ({ employee_number }) => employee_number,
        className: 'tabular-nums',
    },
    {
        key: 'department',
        header: 'Department',
        cell: ({ department }) => department ?? none,
    },
    {
        key: 'position',
        header: 'Position',
        cell: ({ position }) => position ?? none,
    },
    {
        key: 'employment',
        header: 'Employment',
        cell: ({ employment_status }) => employment_status,
    },
    {
        key: 'hired',
        header: 'Date hired',
        sort: 'date_hired',
        cell: ({ date_hired }) => formatShortDate(date_hired),
        className: 'whitespace-nowrap',
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ status, status_label }) =>
            status === 'active' ? (
                status_label
            ) : (
                <span className="text-muted-foreground">{status_label}</span>
            ),
    },
];

export default function Employees({
    employees,
    hasEmployees,
    departments,
    positions,
    employmentStatuses,
    statuses,
    filters,
}: Props) {
    const list = useListState(filters);
    const positionChoices = positions.filter(
        ({ department_id }) =>
            !filters.department || String(department_id) === filters.department,
    );

    return (
        <>
            <Head title="Employees" />
            <Page
                title="Employees"
                actions={
                    hasEmployees && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={importPage()}>
                                    <Upload />
                                    Import
                                </Link>
                            </Button>
                            <ExportDialog total={employees.total} />
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus />
                                    Add employee
                                </Link>
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="employees"
                    list={list}
                    records={employees}
                    columns={columns}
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
                                  {
                                      key: 'position',
                                      label: 'Position',
                                      allLabel: 'All positions',
                                      options: positionChoices.map((item) => ({
                                          value: String(item.id),
                                          label: item.title,
                                      })),
                                  },
                                  {
                                      key: 'employment',
                                      label: 'Employment status',
                                      allLabel: 'Any employment',
                                      options: employmentStatuses,
                                  },
                                  {
                                      key: 'status',
                                      label: 'Employee status',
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
                            title="No employees yet"
                            actions={
                                <>
                                    <Button asChild>
                                        <Link href={create()}>
                                            Add employee
                                        </Link>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={importPage()}>
                                            Import a spreadsheet
                                        </Link>
                                    </Button>
                                </>
                            }
                        >
                            Add people one at a time, or import up to 500 at
                            once from Excel or CSV.
                        </EmptyState>
                    }
                />
            </Page>
        </>
    );
}

Employees.layout = {
    breadcrumbs: [{ title: 'Employees', href: index() }],
};
