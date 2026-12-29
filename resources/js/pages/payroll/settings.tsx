import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { useListState } from '@/hooks/use-list-state';
import {
    edit,
    employee as saveEmployee,
    update,
} from '@/routes/payroll/settings';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type PayRules = {
    id: number;
    name: string;
    employee_number: string;
    position: string | null;
    is_minimum_wage_earner: boolean;
    earns_premiums: boolean;
};

type Props = {
    timing: string;
    isSaved: boolean;
    timings: SelectOption[];
    employees: Paginated<PayRules>;
    filters: ListFilters;
};

export default function PayrollSettings({
    timing,
    isSaved,
    timings,
    employees,
    filters,
}: Props) {
    const list = useListState(filters);
    const form = useForm({ contribution_timing: timing });
    const [saving, setSaving] = useState(false);

    const change = (
        row: PayRules,
        key: 'is_minimum_wage_earner' | 'earns_premiums',
        checked: boolean,
    ) =>
        router.put(
            saveEmployee.url(row.id),
            {
                is_minimum_wage_earner: row.is_minimum_wage_earner,
                earns_premiums: row.earns_premiums,
                [key]: checked,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    const rule = (
        key: 'is_minimum_wage_earner' | 'earns_premiums',
        header: string,
    ): Column<PayRules> => ({
        key,
        header,
        cell: (row) => (
            <Checkbox
                aria-label={`${header}: ${row.name}`}
                checked={row[key]}
                disabled={saving}
                onCheckedChange={(checked) =>
                    change(row, key, checked === true)
                }
            />
        ),
    });

    return (
        <>
            <Head title="Payroll settings" />
            <Page title="Payroll settings">
                <form
                    noValidate
                    className="grid gap-4 rounded-lg border bg-card p-4 sm:p-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(update(), { preserveScroll: true });
                    }}
                >
                    <Field
                        id="contribution_timing"
                        label="SSS, PhilHealth and Pag-IBIG"
                        className="max-w-xl"
                        error={form.errors.contribution_timing}
                        hint="Every choice adds up to the same monthly total. Withholding tax is taken from every payroll."
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={form.data.contribution_timing}
                                onValueChange={(value) =>
                                    form.setData('contribution_timing', value)
                                }
                                options={timings}
                            />
                        )}
                    </Field>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            disabled={
                                form.processing || (isSaved && !form.isDirty)
                            }
                        >
                            {form.processing && <Spinner />}
                            Save
                        </Button>
                        {!isSaved && (
                            <p className="text-sm text-muted-foreground">
                                Not saved yet. Payrolls use this choice until
                                you save another.
                            </p>
                        )}
                    </div>
                </form>

                <section aria-label="Employees" className="grid gap-4">
                    <div>
                        <h2 className="font-medium">Employees</h2>
                        <p className="mt-1 max-w-[90ch] text-sm text-muted-foreground">
                            Minimum wage earners pay no tax on wages, holiday
                            pay, overtime and night differential. Turn off
                            premiums for managers and others whom the rules on
                            overtime, holidays and rest days do not cover.
                        </p>
                    </div>
                    <RecordList
                        label="employees"
                        list={list}
                        records={employees}
                        columns={[
                            {
                                key: 'name',
                                header: 'Name',
                                sort: 'last_name',
                                cell: ({ name, employee_number }) => (
                                    <span>
                                        {name}
                                        <span className="block font-normal text-muted-foreground">
                                            {employee_number}
                                        </span>
                                    </span>
                                ),
                            },
                            {
                                key: 'position',
                                header: 'Position',
                                cell: ({ position }) => position,
                            },
                            rule(
                                'is_minimum_wage_earner',
                                'Minimum wage earner',
                            ),
                            rule('earns_premiums', 'Earns premiums'),
                        ]}
                        searchLabel="Search name or employee ID"
                        empty={
                            <EmptyState title="No employees yet">
                                Their pay rules show here once you add them.
                            </EmptyState>
                        }
                    />
                </section>
            </Page>
        </>
    );
}

PayrollSettings.layout = {
    breadcrumbs: [{ title: 'Payroll settings', href: edit() }],
};
