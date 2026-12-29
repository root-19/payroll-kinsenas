import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { ConfirmDelete } from '@/components/data/confirm-delete';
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
import { RowActions } from '@/components/data/row-actions';
import { peso } from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatShortDate } from '@/lib/dates';
import { destroy, index, store, update } from '@/routes/payroll/pay-items';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type PayItem = {
    id: number;
    employee_id: number;
    employee: string;
    kind: string;
    kind_label: string;
    label: string;
    amount: string;
    tax_treatment: string;
    is_recurring: boolean;
    starts_on: string;
    ends_on: string | null;
};

type Props = {
    items: Paginated<PayItem>;
    employees: SelectOption[];
    kinds: SelectOption[];
    taxTreatments: SelectOption[];
    today: string;
    filters: ListFilters;
};

const taxLabels: Record<string, string> = {
    taxable: 'Taxable',
    non_taxable: 'Not taxable',
    benefit: 'Other benefit',
};

const when = ({ is_recurring, starts_on, ends_on }: PayItem): string => {
    if (!is_recurring) {
        return `Once, ${formatShortDate(starts_on)}`;
    }

    return ends_on
        ? `Every payroll, ${formatShortDate(starts_on)} to ${formatShortDate(ends_on)}`
        : `Every payroll from ${formatShortDate(starts_on)}`;
};

const columns: Column<PayItem>[] = [
    { key: 'employee', header: 'Employee', cell: ({ employee }) => employee },
    {
        key: 'label',
        header: 'Name',
        sort: 'label',
        cell: ({ label, kind_label }) => (
            <span>
                {label}
                <span className="block text-muted-foreground">
                    {kind_label}
                </span>
            </span>
        ),
    },
    {
        key: 'when',
        header: 'When',
        sort: 'starts_on',
        cell: (item) => when(item),
    },
    {
        key: 'tax',
        header: 'Tax',
        cell: ({ tax_treatment }) => taxLabels[tax_treatment],
    },
    {
        key: 'amount',
        header: 'Per payroll',
        sort: 'amount',
        align: 'right',
        cell: ({ amount }) => peso(amount),
    },
];

export default function PayItems({
    items,
    employees,
    kinds,
    taxTreatments,
    today,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<PayItem>();
    const { form, deletion } = dialogs;

    return (
        <>
            <Head title="Allowances and bonuses" />
            <Page
                title="Allowances and bonuses"
                description="Added to each payroll they fall in. Approved payrolls keep their own copy, so changes here do not touch them."
                actions={
                    <Button
                        type="button"
                        onClick={dialogs.add}
                        disabled={employees.length === 0}
                    >
                        <Plus />
                        Add
                    </Button>
                }
            >
                <RecordList
                    label="allowances and bonuses"
                    list={list}
                    records={items}
                    columns={columns}
                    searchLabel="Search name or employee ID"
                    filters={[
                        {
                            key: 'kind',
                            label: 'Kind',
                            allLabel: 'All kinds',
                            options: kinds,
                        },
                        {
                            key: 'repeats',
                            label: 'When',
                            allLabel: 'Any time',
                            options: [
                                { value: 'every', label: 'Every payroll' },
                                { value: 'once', label: 'Once' },
                            ],
                        },
                    ]}
                    actions={(item) => (
                        <RowActions
                            name={`${item.label} of ${item.employee}`}
                            onEdit={() => dialogs.edit(item)}
                            onDelete={() => dialogs.askDelete(item)}
                        />
                    )}
                    empty={
                        <EmptyState title="No allowances or bonuses yet">
                            {employees.length === 0
                                ? 'Add employees first, then give them allowances or bonuses here.'
                                : 'Add a transport allowance that repeats every payroll, or a bonus that is paid once.'}
                        </EmptyState>
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={
                    form.record
                        ? `Edit ${form.record.label}`
                        : 'Add allowance or bonus'
                }
            >
                <PayItemForm
                    item={form.record}
                    {...{ employees, kinds, taxTreatments, today }}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={`${deletion.record.label} of ${deletion.record.employee}`}
                    url={destroy.url(deletion.record.id)}
                >
                    Approved payrolls keep it. Drafts lose it once their figures
                    are updated.
                </ConfirmDelete>
            )}
        </>
    );
}

function PayItemForm({
    item,
    employees,
    kinds,
    taxTreatments,
    today,
    onSaved,
}: {
    item: PayItem | null;
    employees: SelectOption[];
    kinds: SelectOption[];
    taxTreatments: SelectOption[];
    today: string;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        employee_id: item ? String(item.employee_id) : '',
        kind: item?.kind ?? 'allowance',
        label: item?.label ?? '',
        amount: item?.amount ?? '',
        tax_treatment: item?.tax_treatment ?? 'taxable',
        is_recurring: item?.is_recurring ?? true,
        starts_on: item?.starts_on ?? today,
        ends_on: item?.ends_on ?? '',
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel={item ? 'Save changes' : 'Add'}
            onSubmit={(form) =>
                submit(item ? update(item.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            <Field id="employee_id" label="Employee" error={errors.employee_id}>
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.employee_id}
                        onValueChange={(value) => setData('employee_id', value)}
                        options={employees}
                    />
                )}
            </Field>
            <Field id="kind" label="Kind" error={errors.kind}>
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.kind}
                        // A bonus counts toward the yearly tax-free limit
                        // unless the user says otherwise.
                        onValueChange={(kind) =>
                            setData({
                                ...data,
                                kind,
                                tax_treatment:
                                    kind === 'bonus' ? 'benefit' : 'taxable',
                                is_recurring: kind !== 'bonus',
                            })
                        }
                        options={kinds}
                    />
                )}
            </Field>
            <Field id="label" label="Name on the payslip" error={errors.label}>
                {(control) => (
                    <Input
                        {...control}
                        maxLength={100}
                        value={data.label}
                        onChange={(event) =>
                            setData('label', event.target.value)
                        }
                    />
                )}
            </Field>
            <Field
                id="amount"
                label="Amount per payroll"
                error={errors.amount}
                hint="For a monthly amount paid over two cut-offs, enter half of it."
            >
                {(control) => (
                    <Input
                        {...control}
                        inputMode="decimal"
                        placeholder="0.00"
                        value={data.amount}
                        onChange={(event) =>
                            setData('amount', event.target.value)
                        }
                    />
                )}
            </Field>
            <Field
                id="tax_treatment"
                label="Tax"
                error={errors.tax_treatment}
                hint="Choose Not taxable only for benefits the BIR exempts, such as de minimis benefits within their limits."
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.tax_treatment}
                        onValueChange={(value) =>
                            setData('tax_treatment', value)
                        }
                        options={taxTreatments}
                    />
                )}
            </Field>
            <Field
                id="is_recurring"
                label="When it is paid"
                error={errors.is_recurring}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.is_recurring ? 'every' : 'once'}
                        onValueChange={(value) =>
                            setData('is_recurring', value === 'every')
                        }
                        options={[
                            { value: 'every', label: 'Every payroll' },
                            { value: 'once', label: 'Once' },
                        ]}
                    />
                )}
            </Field>
            <Field
                id="starts_on"
                label={data.is_recurring ? 'First day' : 'Date'}
                error={errors.starts_on}
                hint={
                    data.is_recurring
                        ? undefined
                        : 'Paid with the cut-off that includes this date.'
                }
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
            {data.is_recurring && (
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
                            onChange={(event) =>
                                setData('ends_on', event.target.value)
                            }
                        />
                    )}
                </Field>
            )}
        </SheetForm>
    );
}

PayItems.layout = {
    breadcrumbs: [{ title: 'Allowances and bonuses', href: index() }],
};
