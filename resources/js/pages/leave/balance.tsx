import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { YearSelect } from '@/components/leave/year-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatShortDate } from '@/lib/dates';
import type { Balance } from '@/lib/leave';
import { balanceParts, formatLeaveDates, formatLeaveDays } from '@/lib/leave';
import { show as employeeProfile } from '@/routes/employees';
import { adjust, index, setUp, show } from '@/routes/leave/balances';
import { create, show as showRequest } from '@/routes/leave/requests';
import type { SelectOption } from '@/types';

type TypeBalance = Balance & {
    id: number;
    name: string;
    basis: 'yearly' | 'event' | 'none';
    proposal: { days: number; reason: string; check: string | null };
};

type Adjustment = {
    id: number;
    type: string | null;
    days: number;
    reason: string;
    by: string | null;
    on: string | null;
};

type Request = {
    id: number;
    type: string;
    start_date: string;
    end_date: string;
    days: number;
    status_label: string;
};

type Props = {
    employee: {
        id: number;
        name: string;
        employee_number: string;
        employment_status: string;
        date_hired: string;
        regularized_on: string | null;
    };
    balances: TypeBalance[];
    adjustments: Adjustment[];
    requests: Request[];
    year: string;
    years: SelectOption[];
    isClosed: boolean;
};

const balanceColumns: Column<TypeBalance>[] = [
    { key: 'name', header: 'Leave type', cell: ({ name }) => name },
    {
        key: 'given',
        header: 'Days given',
        className: 'text-muted-foreground',
        cell: (balance) =>
            balance.basis !== 'yearly'
                ? 'No yearly balance'
                : balance.is_set_up
                  ? balanceParts(balance)
                  : `${balanceParts(balance)}. ${balance.proposal.days > 0 ? `Proposed: ${formatLeaveDays(balance.proposal.days)}.` : balance.proposal.reason}`,
    },
    { key: 'used', header: 'Used', align: 'right', cell: ({ used }) => used },
    {
        key: 'pending',
        header: 'Pending',
        align: 'right',
        cell: ({ pending }) => pending,
    },
    {
        key: 'available',
        header: 'Available',
        align: 'right',
        cell: ({ basis, available }) =>
            basis === 'yearly' && (
                <span
                    className={
                        available < 0
                            ? 'font-semibold text-destructive-foreground'
                            : 'font-semibold'
                    }
                >
                    {available}
                </span>
            ),
    },
];

const requestColumns: Column<Request>[] = [
    {
        key: 'type',
        header: 'Leave type',
        cell: ({ id, type }) => (
            <Link
                href={showRequest(id)}
                className="underline-offset-4 hover:underline"
            >
                {type}
            </Link>
        ),
    },
    { key: 'dates', header: 'Dates', cell: formatLeaveDates },
    { key: 'days', header: 'Days', align: 'right', cell: ({ days }) => days },
    {
        key: 'status',
        header: 'Status',
        cell: ({ status_label }) => status_label,
    },
];

const adjustmentColumns: Column<Adjustment>[] = [
    { key: 'type', header: 'Leave type', cell: ({ type }) => type },
    {
        key: 'days',
        header: 'Days',
        align: 'right',
        cell: ({ days }) => (days > 0 ? `+${days}` : days),
    },
    { key: 'reason', header: 'Reason', cell: ({ reason }) => reason },
    {
        key: 'by',
        header: 'Changed by',
        cell: ({ by, on }) =>
            [by, on && formatShortDate(on)].filter(Boolean).join(', '),
    },
];

export default function EmployeeBalance(props: Props) {
    const { employee, balances, adjustments, requests, year, isClosed } = props;
    const [adjusting, setAdjusting] = useState(false);
    const yearly = balances.filter(({ basis }) => basis === 'yearly');
    const toSetUp = yearly.some(
        ({ is_set_up, proposal }) => !is_set_up && proposal.days > 0,
    );

    return (
        <>
            <Head title={`Leave of ${employee.name}`} />
            <Page
                title={`Leave of ${employee.name}`}
                description={[
                    employee.employee_number,
                    employee.employment_status,
                    `hired ${formatShortDate(employee.date_hired)}`,
                    employee.regularized_on &&
                        `regular since ${formatShortDate(employee.regularized_on)}`,
                ]
                    .filter(Boolean)
                    .join(', ')}
                actions={
                    <>
                        <YearSelect
                            url={show.url(employee.id)}
                            year={year}
                            years={props.years}
                        />
                        <Button asChild variant="outline">
                            <Link href={employeeProfile(employee.id)}>
                                Profile
                            </Link>
                        </Button>
                        {!isClosed && yearly.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAdjusting(true)}
                            >
                                Adjust balance
                            </Button>
                        )}
                        <Button asChild>
                            <Link
                                href={create({
                                    query: { employee: employee.id },
                                })}
                            >
                                File leave
                            </Link>
                        </Button>
                    </>
                }
            >
                {isClosed && (
                    <p className="text-sm text-muted-foreground">
                        Leave for {year} is closed and can no longer change.
                    </p>
                )}
                <Part title="Balances">
                    {balances.length === 0 ? (
                        <EmptyState title="No leave types with a yearly balance" />
                    ) : (
                        <DataTable
                            label="balances"
                            columns={balanceColumns}
                            rows={balances}
                        />
                    )}
                    {toSetUp && !isClosed && (
                        <p className="text-sm">
                            <Link
                                href={setUp({ query: { year } })}
                                className="underline underline-offset-4"
                            >
                                Review the days not set up yet
                            </Link>
                        </p>
                    )}
                </Part>
                <Part title="Requests">
                    {requests.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No requests in {year}.
                        </p>
                    ) : (
                        <DataTable
                            label="requests"
                            columns={requestColumns}
                            rows={requests}
                        />
                    )}
                </Part>
                <Part title="Adjustments">
                    {adjustments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No adjustments in {year}.
                        </p>
                    ) : (
                        <DataTable
                            label="adjustments"
                            columns={adjustmentColumns}
                            rows={adjustments}
                        />
                    )}
                </Part>
            </Page>

            <FormSheet
                open={adjusting}
                onOpenChange={setAdjusting}
                title="Adjust balance"
                description={`${employee.name}, ${year}`}
            >
                <AdjustForm
                    employeeId={employee.id}
                    year={year}
                    types={yearly}
                    onSaved={() => setAdjusting(false)}
                />
            </FormSheet>
        </>
    );
}

function Part({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section aria-label={title} className="grid gap-3">
            <h2 className="font-medium">{title}</h2>
            {children}
        </section>
    );
}

function AdjustForm({
    employeeId,
    year,
    types,
    onSaved,
}: {
    employeeId: number;
    year: string;
    types: TypeBalance[];
    onSaved: () => void;
}) {
    const { data, setData, post, errors, processing } = useForm({
        year,
        leave_type_id: String(types[0]?.id ?? ''),
        days: '',
        reason: '',
    });
    const type = types.find(({ id }) => String(id) === data.leave_type_id);

    return (
        <SheetForm
            processing={processing}
            submitLabel="Save adjustment"
            onSubmit={(form) =>
                post(adjust.url(employeeId), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            <Field
                id="leave_type_id"
                label="Leave type"
                error={errors.leave_type_id}
                hint={type && `${type.available} available now.`}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.leave_type_id}
                        onValueChange={(value) =>
                            setData('leave_type_id', value)
                        }
                        options={types.map(({ id, name }) => ({
                            value: String(id),
                            label: name,
                        }))}
                    />
                )}
            </Field>
            <Field
                id="days"
                label="Days"
                error={errors.days}
                hint="1.5 adds days, -1.5 takes them away."
            >
                {(control) => (
                    <Input
                        {...control}
                        required
                        maxLength={7}
                        value={data.days}
                        onChange={(event) =>
                            setData('days', event.target.value)
                        }
                    />
                )}
            </Field>
            <Field
                id="reason"
                label="Reason"
                error={errors.reason}
                hint="Kept with your name and the date."
            >
                {(control) => (
                    <Input
                        {...control}
                        required
                        maxLength={255}
                        value={data.reason}
                        onChange={(event) =>
                            setData('reason', event.target.value)
                        }
                    />
                )}
            </Field>
        </SheetForm>
    );
}

EmployeeBalance.layout = {
    breadcrumbs: [{ title: 'Leave Balances', href: index() }],
};
