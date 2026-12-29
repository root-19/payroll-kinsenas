import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Field } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import type { Loan } from '@/components/payroll/loan';
import { loanStates } from '@/components/payroll/loan';
import { Figures, peso } from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatShortDate } from '@/lib/dates';
import { index, payment } from '@/routes/payroll/loans';
import { show as runPage } from '@/routes/payroll/runs';
import type { Paginated } from '@/types';

type Entry = {
    id: number;
    kind: 'deduction' | 'reversal' | 'payment';
    entry_date: string;
    amount: string;
    balance_after: string;
    note: string | null;
    payroll_run_id: number | null;
};

type Props = { loan: Loan; entries: Paginated<Entry>; today: string };

const kinds: Record<Entry['kind'], string> = {
    deduction: 'Payroll deduction',
    reversal: 'Put back',
    payment: 'Payment',
};

const columns: Column<Entry>[] = [
    {
        key: 'date',
        header: 'Date',
        cell: ({ entry_date }) => formatShortDate(entry_date),
    },
    {
        key: 'kind',
        header: 'Entry',
        cell: ({ kind, payroll_run_id }) =>
            payroll_run_id === null ? (
                kinds[kind]
            ) : (
                <Link
                    href={runPage(payroll_run_id)}
                    className="underline underline-offset-4"
                >
                    {kinds[kind]}
                </Link>
            ),
    },
    {
        key: 'note',
        header: 'Note',
        hideOnPhone: true,
        cell: ({ kind, note }) => (kind === 'deduction' ? null : note),
    },
    {
        key: 'amount',
        header: 'Amount',
        align: 'right',
        cell: ({ amount }) => peso(amount),
    },
    {
        key: 'balance',
        header: 'Balance after',
        align: 'right',
        cell: ({ balance_after }) => peso(balance_after),
    },
];

export default function LoanLedger({ loan, entries, today }: Props) {
    const [paying, setPaying] = useState(false);

    return (
        <>
            <Head title={`${loan.name} of ${loan.employee}`} />
            <Page
                title={`${loan.name} of ${loan.employee}`}
                description={`${loanStates[loan.state]}. Starts ${formatShortDate(loan.starts_on)}.`}
                actions={
                    loan.state !== 'paid' && (
                        <Button type="button" onClick={() => setPaying(true)}>
                            Record a payment
                        </Button>
                    )
                }
            >
                <Figures
                    items={[
                        {
                            label: 'Amount to collect',
                            value: peso(loan.amount),
                        },
                        {
                            label: 'Per payroll',
                            value: peso(loan.amortization),
                        },
                        {
                            label: 'Balance',
                            value: peso(loan.balance),
                            strong: true,
                        },
                    ]}
                />
                {entries.total === 0 ? (
                    <EmptyState title="Nothing collected yet">
                        Deductions show here once a payroll is approved.
                    </EmptyState>
                ) : (
                    <DataTable
                        label="ledger entries"
                        columns={columns}
                        rows={entries.data}
                    />
                )}
                {entries.last_page > 1 && (
                    <nav
                        aria-label="Pages of the ledger"
                        className="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        {(['Newer', 'Older'] as const).map((label) => {
                            const page =
                                entries.current_page +
                                (label === 'Older' ? 1 : -1);

                            return (
                                <Button
                                    key={label}
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={
                                        page < 1 || page > entries.last_page
                                    }
                                    onClick={() =>
                                        router.reload({ data: { page } })
                                    }
                                >
                                    {label}
                                </Button>
                            );
                        })}
                        Page {entries.current_page} of {entries.last_page}
                    </nav>
                )}
            </Page>
            <FormSheet
                open={paying}
                onOpenChange={setPaying}
                title="Record a payment"
                description={`Money paid back outside payroll. ${peso(loan.balance)} is left.`}
            >
                <PaymentForm
                    loan={loan}
                    today={today}
                    onSaved={() => setPaying(false)}
                />
            </FormSheet>
        </>
    );
}

function PaymentForm({
    loan,
    today,
    onSaved,
}: {
    loan: Loan;
    today: string;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        amount: '',
        entry_date: today,
        note: '',
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel="Record payment"
            onSubmit={(form) =>
                submit(payment(loan.id), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            <Field id="amount" label="Amount" error={errors.amount}>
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
            <Field id="entry_date" label="Date" error={errors.entry_date}>
                {(control) => (
                    <Input
                        {...control}
                        type="date"
                        max={today}
                        value={data.entry_date}
                        onChange={(event) =>
                            setData('entry_date', event.target.value)
                        }
                    />
                )}
            </Field>
            <Field id="note" label="Note" optional error={errors.note}>
                {(control) => (
                    <Input
                        {...control}
                        maxLength={200}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                    />
                )}
            </Field>
        </SheetForm>
    );
}

LoanLedger.layout = { breadcrumbs: [{ title: 'Loans', href: index() }] };
