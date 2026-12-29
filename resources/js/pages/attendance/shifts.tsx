import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { shiftTimes } from '@/components/attendance/schedule-text';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useListState } from '@/hooks/use-list-state';
import { formatRange, formatShortDate, formatWorkDays } from '@/lib/dates';
import { index, store } from '@/routes/attendance/shifts';
import { create as shuffle } from '@/routes/attendance/shifts/shuffle';
import { show as weekSchedule } from '@/routes/attendance/shifts/week';
import { index as workShifts } from '@/routes/company/work-shifts';
import { create as addEmployee } from '@/routes/employees';
import type { ListFilters, Paginated } from '@/types';

type Shift = {
    name: string;
    starts_at: string;
    ends_at: string;
    work_days: number[];
};

type Assignment = {
    id: number;
    starts_on: string;
    ends_on: string | null;
    shift: Shift;
};

type Employee = {
    id: number;
    employee_number: string;
    name: string;
    photo_url: string | null;
    department: string | null;
    /** Newest first. */
    assignments: Assignment[];
};

type Props = {
    employees: Paginated<Employee>;
    today: string;
    counts: { all: number; unassigned: number };
    shifts: (Shift & { id: number; is_active: boolean })[];
    departments: { id: number; name: string }[];
    periodStart: string;
    filters: ListFilters;
};

const period = ({ starts_on, ends_on }: Assignment): string =>
    ends_on
        ? formatRange(starts_on, ends_on)
        : `From ${formatShortDate(starts_on)}`;

const people = (count: number): string =>
    count === 1 ? '1 employee' : `${count} employees`;

export default function ShiftAssignments(props: Props) {
    const { employees, today, counts, shifts, departments, filters } = props;
    const list = useListState(filters);
    const [selected, setSelected] = useState<number[]>([]);
    const [assigning, setAssigning] = useState(false);
    const [history, setHistory] = useState<Employee | null>(null);
    const [historyOpen, setHistoryOpen] = useState(false);

    const picked = employees.data.filter(({ id }) => selected.includes(id));
    const canAssign = shifts.some(({ is_active }) => is_active);

    const columns: Column<Employee>[] = [
        {
            key: 'name',
            header: 'Name',
            sort: 'last_name',
            cell: ({ id, name, photo_url, employee_number }) => (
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
                    <EmployeePhoto name={name} url={photo_url} />
                    <span>
                        {name}
                        <span className="block font-normal text-muted-foreground">
                            {employee_number}
                        </span>
                    </span>
                </div>
            ),
        },
        {
            key: 'department',
            header: 'Department',
            cell: ({ department }) =>
                department ?? (
                    <span className="text-muted-foreground">Not set</span>
                ),
        },
        {
            key: 'shift',
            header: 'Shift today',
            cell: ({ assignments }) => {
                const current = currentOf(assignments, today);

                return current ? (
                    <span>
                        {current.shift.name}
                        <span className="block text-muted-foreground">
                            {shiftTimes(current.shift)},{' '}
                            {formatWorkDays(current.shift.work_days)}
                        </span>
                    </span>
                ) : (
                    <span className="text-gold-ink">No shift</span>
                );
            },
        },
        {
            key: 'period',
            header: 'Dates',
            cell: ({ assignments }) => {
                const current = currentOf(assignments, today);
                const next = assignments.findLast(
                    ({ starts_on }) => starts_on > today,
                );

                return (
                    <span>
                        {current && period(current)}
                        {next && (
                            <span className="block text-muted-foreground">
                                Next: {next.shift.name},{' '}
                                {formatShortDate(next.starts_on)}
                            </span>
                        )}
                    </span>
                );
            },
        },
    ];

    return (
        <>
            <Head title="Shift Assignment" />
            <Page
                title="Shift Assignment"
                description="The shift sets the times filled in on Daily Attendance, the rest days, and what counts as late, undertime and overtime."
                actions={
                    counts.all > 0 &&
                    canAssign && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={weekSchedule()}>
                                    Weekly schedule
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={shuffle()}>Shuffle shifts</Link>
                            </Button>
                            <Button
                                type="button"
                                onClick={() => setAssigning(true)}
                            >
                                {picked.length > 0
                                    ? `Assign shift to ${picked.length} selected`
                                    : 'Assign shift'}
                            </Button>
                        </>
                    )
                }
            >
                {counts.all > 0 && !canAssign && (
                    <EmptyState
                        title="No active work shifts"
                        actions={
                            <Button asChild>
                                <Link href={workShifts()}>Add work shifts</Link>
                            </Button>
                        }
                    >
                        Add the hours your people work, then assign them here.
                    </EmptyState>
                )}
                {employees.data.length > 0 && canAssign && (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <Checkbox
                            id="select-page"
                            checked={picked.length === employees.data.length}
                            onCheckedChange={(checked) =>
                                setSelected(
                                    checked === true
                                        ? employees.data.map(({ id }) => id)
                                        : [],
                                )
                            }
                        />
                        <Label htmlFor="select-page">
                            {picked.length > 0
                                ? `${picked.length} selected`
                                : 'Select all on this page'}
                        </Label>
                        {counts.unassigned > 0 && (
                            <span className="ml-auto text-gold-ink">
                                {people(counts.unassigned)} without a shift
                                today
                            </span>
                        )}
                    </div>
                )}
                <RecordList
                    label="employees"
                    list={list}
                    records={employees}
                    columns={columns}
                    isEmpty={counts.all === 0}
                    searchLabel="Search name or employee ID"
                    filters={
                        counts.all > 0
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
                                      key: 'shift',
                                      label: 'Shift today',
                                      allLabel: 'Any shift',
                                      options: [
                                          { value: 'none', label: 'No shift' },
                                          ...shifts.map(({ id, name }) => ({
                                              value: String(id),
                                              label: name,
                                          })),
                                      ],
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
                            Add your employees first, then assign their shifts.
                        </EmptyState>
                    }
                    actions={(employee) =>
                        employee.assignments.length > 0 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                aria-label={`Shift history of ${employee.name}`}
                                onClick={() => {
                                    setHistory(employee);
                                    setHistoryOpen(true);
                                }}
                            >
                                History
                            </Button>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={assigning}
                onOpenChange={setAssigning}
                title="Assign shift"
            >
                <AssignForm
                    {...props}
                    selected={picked}
                    onSaved={() => {
                        setAssigning(false);
                        setSelected([]);
                    }}
                />
            </FormSheet>
            <FormSheet
                open={historyOpen}
                onOpenChange={setHistoryOpen}
                title={`Shifts of ${history?.name ?? ''}`}
            >
                <ul className="divide-y overflow-y-auto px-5 text-sm">
                    {history?.assignments.map((item) => (
                        <li key={item.id} className="py-3">
                            <p className="font-medium">
                                {item.shift.name}
                                {item ===
                                    currentOf(history.assignments, today) && (
                                    <span className="font-normal text-gold-ink">
                                        {' '}
                                        today
                                    </span>
                                )}
                            </p>
                            <p className="text-muted-foreground">
                                {period(item)}
                            </p>
                            <p className="text-muted-foreground">
                                {shiftTimes(item.shift)},{' '}
                                {formatWorkDays(item.shift.work_days)}
                            </p>
                        </li>
                    ))}
                </ul>
            </FormSheet>
        </>
    );
}

function currentOf(
    assignments: Assignment[],
    today: string,
): Assignment | undefined {
    return assignments.find(
        ({ starts_on, ends_on }) =>
            starts_on <= today && (ends_on === null || ends_on >= today),
    );
}

function AssignForm({
    counts,
    shifts,
    departments,
    periodStart,
    today,
    selected,
    onSaved,
}: Props & { selected: Employee[]; onSaved: () => void }) {
    const active = shifts.filter(({ is_active }) => is_active);
    const target =
        selected.length > 0
            ? 'selected'
            : counts.unassigned > 0
              ? 'unassigned'
              : 'all';
    const { data, setData, post, processing, errors } = useForm({
        target,
        employee_ids: selected.map(({ id }) => id),
        department_id: '',
        work_shift_id: String(active[0]?.id ?? ''),
        // People without a shift are catching up; others change from today.
        starts_on: target === 'unassigned' ? periodStart : today,
        ends_on: '',
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel="Assign"
            onSubmit={(form) =>
                post(store.url(), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            <Field
                id="target"
                label="Who"
                error={errors.target ?? errors.employee_ids}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.target}
                        onValueChange={(value) => setData('target', value)}
                        options={[
                            ...(selected.length > 0
                                ? [
                                      {
                                          value: 'selected',
                                          label: `Selected (${selected.length})`,
                                      },
                                  ]
                                : []),
                            {
                                value: 'unassigned',
                                label: `Without a shift today (${counts.unassigned})`,
                            },
                            ...(departments.length > 0
                                ? [{ value: 'department', label: 'Department' }]
                                : []),
                            {
                                value: 'all',
                                label: `All employees (${counts.all})`,
                            },
                        ]}
                    />
                )}
            </Field>
            {data.target === 'department' && (
                <Field
                    id="department_id"
                    label="Department"
                    error={errors.department_id}
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={data.department_id}
                            onValueChange={(value) =>
                                setData('department_id', value)
                            }
                            options={departments.map(({ id, name }) => ({
                                value: String(id),
                                label: name,
                            }))}
                        />
                    )}
                </Field>
            )}
            <Field
                id="work_shift_id"
                label="Shift"
                error={errors.work_shift_id}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.work_shift_id}
                        onValueChange={(value) =>
                            setData('work_shift_id', value)
                        }
                        options={active.map((shift) => ({
                            value: String(shift.id),
                            label: `${shift.name}, ${shiftTimes(shift)}`,
                        }))}
                    />
                )}
            </Field>
            <div className="grid gap-5 sm:grid-cols-2">
                <Field
                    id="starts_on"
                    label="First day"
                    error={errors.starts_on}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="date"
                            value={data.starts_on}
                            onChange={(event) =>
                                setData('starts_on', event.target.value)
                            }
                        />
                    )}
                </Field>
                <Field
                    id="ends_on"
                    label="Last day"
                    optional
                    error={errors.ends_on}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="date"
                            value={data.ends_on}
                            min={data.starts_on}
                            onChange={(event) =>
                                setData('ends_on', event.target.value)
                            }
                        />
                    )}
                </Field>
            </div>
            <p className="text-sm text-muted-foreground">
                This replaces any shift already set for these dates. With a last
                day, the earlier shift continues after it. Attendance that is
                already saved keeps its shift.
            </p>
        </SheetForm>
    );
}

ShiftAssignments.layout = {
    breadcrumbs: [{ title: 'Shift Assignment', href: index() }],
};
