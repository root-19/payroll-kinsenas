import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { CheckboxField, Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { RowActions } from '@/components/data/row-actions';
import type { Loan } from '@/components/payroll/loan';
import { loanStates } from '@/components/payroll/loan';
import { peso } from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatShortDate } from '@/lib/dates';
import { destroy, index, show, store, update } from '@/routes/payroll/loans';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Props = {
    loans: Paginated<Loan>;
    employees: SelectOption[];
    types: SelectOption[];
    today: string;
    filters: ListFilters;
};

const columns: Column<Loan>[] = [
    {
        key: 'employee',
        header: 'Employee',
        cell: ({ id, employee }) => (
            <Link
                href={show(id)}
                className="underline-offset-4 hover:underline"
            >
                {employee}
            </Link>
        ),
    },
    {
        key: 'name',
        header: 'Loan',
        cell: ({ name, type_label }) => (
            <span>
                {name}
                {name !== type_label && (
                    <span className="block text-muted-foreground">
                        {type_label}
                    </span>
                )}
            </span>
        ),
    },
    {
        key: 'starts_on',
        header: 'Starts',
        sort: 'starts_on',
        cell: ({ starts_on }) => formatShortDate(starts_on),
    },
    {
        key: 'amount',
        header: 'Amount',
        sort: 'amount',
        align: 'right',
        cell: ({ amount }) => peso(amount),
    },
    {
        key: 'amortization',
        header: 'Per payroll',
        align: 'right',
        cell: ({ amortization }) => peso(amortization),
    },
    {
        key: 'balance',
        header: 'Balance',
        sort: 'balance',
        align: 'right',
        cell: ({ balance }) => peso(balance),
    },
    {
        key: 'state',
        header: 'Status',
        cell: ({ state }) => loanStates[state],
    },
];

export default function Loans({
    loans,
    employees,
    types,
    today,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<Loan>();
    const { form, deletion } = dialogs;

    return (
        <>
            <Head title="Loans" />
            <Page
                title="Loans and cash advances"
                description="Deducted from each payroll until the balance is zero. The balance only changes when a payroll is approved or you record a payment."
                actions={
                    <Button
                        type="button"
                        onClick={dialogs.add}
                        disabled={employees.length === 0}
                    >
                        <Plus />
                        Add loan
                    </Button>
                }
            >
                <RecordList
                    label="loans"
                    list={list}
                    records={loans}
                    columns={columns}
                    searchLabel="Search name or employee ID"
                    filters={[
                        {
                            key: 'type',
                            label: 'Type',
                            allLabel: 'All types',
                            options: types,
                        },
                        {
                            key: 'state',
                            label: 'Status',
                            allLabel: 'Any status',
                            options: Object.entries(loanStates).map(
                                ([value, label]) => ({ value, label }),
                            ),
                        },
                    ]}
                    actions={(loan) => (
                        <RowActions
                            name={`${loan.name} of ${loan.employee}`}
                            onEdit={() => dialogs.edit(loan)}
                            onDelete={() => dialogs.askDelete(loan)}
                        />
                    )}
                    empty={
                        <EmptyState title="No loans yet">
                            {employees.length === 0
                                ? 'Add employees first. Their cash advances, company loans, SSS loans and Pag-IBIG loans go here.'
                                : 'Add cash advances, company loans, SSS loans and Pag-IBIG loans here, with what is left to collect.'}
                        </EmptyState>
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit loan' : 'Add loan'}
                description={
                    form.record
                        ? `${form.record.name} of ${form.record.employee}, ${peso(form.record.balance)} left.`
                        : undefined
                }
            >
                <LoanForm
                    loan={form.record}
                    employees={employees}
                    types={types}
                    today={today}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={`${deletion.record.name} of ${deletion.record.employee}`}
                    url={destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

function LoanForm({
    loan,
    employees,
    types,
    today,
    onSaved,
}: {
    loan: Loan | null;
    employees: SelectOption[];
    types: SelectOption[];
    today: string;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        employee_id: loan ? String(loan.employee_id) : '',
        type: loan?.type ?? types[0].value,
        label: loan?.label ?? '',
        amount: loan?.amount ?? '',
        amortization: loan?.amortization ?? '',
        starts_on: loan?.starts_on ?? today,
        is_paused: loan?.is_paused ?? false,
    });
    const text = (key: 'label' | 'amount' | 'amortization') => ({
        value: data[key],
        onChange: (event: { target: { value: string } }) =>
            setData(key, event.target.value),
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel={loan ? 'Save changes' : 'Add loan'}
            onSubmit={(form) =>
                submit(loan ? update(loan.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            {!loan && (
                <>
                    <Field
                        id="employee_id"
                        label="Employee"
                        error={errors.employee_id}
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={data.employee_id}
                                onValueChange={(value) =>
                                    setData('employee_id', value)
                                }
                                options={employees}
                            />
                        )}
                    </Field>
                    <Field id="type" label="Type" error={errors.type}>
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={data.type}
                                onValueChange={(value) =>
                                    setData('type', value)
                                }
                                options={types}
                            />
                        )}
                    </Field>
                    <Field
                        id="amount"
                        label="Amount to collect"
                        error={errors.amount}
                        hint="Include interest. For a loan that is partly paid, enter what is left."
                    >
                        {(control) => (
                            <Input
                                {...control}
                                {...text('amount')}
                                inputMode="decimal"
                                placeholder="0.00"
                            />
                        )}
                    </Field>
                </>
            )}
            <Field
                id="amortization"
                label="Deduction per payroll"
                error={errors.amortization}
                hint="For a monthly amortization paid over two cut-offs, enter half of it."
            >
                {(control) => (
                    <Input
                        {...control}
                        {...text('amortization')}
                        inputMode="decimal"
                        placeholder="0.00"
                    />
                )}
            </Field>
            <Field
                id="starts_on"
                label="Start date"
                error={errors.starts_on}
                hint="Deducted from the first payday on or after this date."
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
                id="label"
                label="Name on the payslip"
                optional
                error={errors.label}
            >
                {(control) => (
                    <Input {...control} {...text('label')} maxLength={100} />
                )}
            </Field>
            <CheckboxField
                id="is_paused"
                label="Pause deductions"
                checked={data.is_paused}
                onCheckedChange={(checked) => setData('is_paused', checked)}
            />
        </SheetForm>
    );
}

Loans.layout = { breadcrumbs: [{ title: 'Loans', href: index() }] };
