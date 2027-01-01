import { Head, Link, router, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useState } from 'react';
import BankStatementController from '@/actions/App/Http/Controllers/BankRecon/BankStatementController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatRange, formatShortDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index as transactions } from '@/routes/bank-recon';
import { destroy, index } from '@/routes/bank-recon/statements';
import type { SelectOption } from '@/types';

const FIELDS = [
    { key: 'date', label: 'Date' },
    { key: 'reference', label: 'Reference number' },
    { key: 'description', label: 'Description' },
    { key: 'counterparty', label: 'From or to (counterparty)' },
    { key: 'debit', label: 'Money out (debit)' },
    { key: 'credit', label: 'Money in (credit)' },
    { key: 'amount', label: 'One amount column' },
    { key: 'indicator', label: 'Credit or debit word' },
    { key: 'balance', label: 'Balance' },
] as const;

type FieldKey = (typeof FIELDS)[number]['key'];

type Mapping = {
    header_row: number;
    date_order: 'mdy' | 'dmy';
    columns: Record<FieldKey, number | null>;
};

type UploadedFile = {
    kind: 'columns';
    file: string;
    account: string;
    /** The first rows of the file, as they are. */
    rows: { line: number; cells: string[] }[];
    columnCount: number;
    mapping: Mapping;
    /** True when the setup was saved at an earlier import of the account. */
    isSaved: boolean;
    /** True when a setup was saved, but for a file with other columns. */
    hasOtherColumns: boolean;
};

/** A PDF needs no column step: its rows are shown as they were read. */
type UploadedPdf = {
    kind: 'pdf';
    file: string;
    account: string;
    lines: {
        date: string;
        counterparty: string | null;
        description: string | null;
        reference: string | null;
        debit: string;
        credit: string;
    }[];
    totalIn: string;
    totalOut: string;
    periodStart: string | null;
    periodEnd: string | null;
    withoutReference: number;
    mapping: Mapping;
};

type Statement = {
    id: number;
    account: string;
    file: string;
    period_start: string | null;
    period_end: string | null;
    /** CSV, XLSX or PDF. Not known for uploads from before it was kept. */
    type: string | null;
    rows: number;
    skipped: number;
    flagged: number;
    uploaded_by: string;
    uploaded_on: string | null;
    uploaded_at: string | null;
};

type Props = {
    upload: UploadedFile | UploadedPdf | null;
    accounts: string[];
    statements: Statement[];
    maxRows: number;
};

/** Keeps a long choice inside its own column of the grid. */
const FIT = 'min-w-0 grid-cols-[minmax(0,1fr)]';

const money = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** Radix selects cannot hold an empty value. */
const NONE = 'none';

/** 0 to A, 1 to B, as in a spreadsheet. */
const letter = (column: number): string =>
    (column >= 26 ? String.fromCharCode(64 + Math.floor(column / 26)) : '') +
    String.fromCharCode(65 + (column % 26));

export default function BankStatements({
    upload,
    accounts,
    statements,
    maxRows,
}: Props) {
    return (
        <>
            <Head title="Upload statement" />
            <Page
                title={
                    upload
                        ? upload.kind === 'pdf'
                            ? 'Check the transactions'
                            : 'Check the columns'
                        : 'Upload statement'
                }
                description={
                    upload
                        ? undefined
                        : 'Each upload adds the transactions of one statement to Bank Record. Lines that an earlier statement of the same account already has are skipped.'
                }
            >
                {upload?.kind === 'pdf' ? (
                    <PdfPreview upload={upload} />
                ) : upload ? (
                    <Columns key={upload.file} upload={upload} />
                ) : (
                    <>
                        <UploadForm accounts={accounts} maxRows={maxRows} />
                        <StatementList statements={statements} />
                    </>
                )}
            </Page>
        </>
    );
}

function UploadForm({
    accounts,
    maxRows,
}: {
    accounts: string[];
    maxRows: number;
}) {
    const { data, setData, submit, errors, processing, clearErrors } = useForm<{
        account_label: string;
        file: File | null;
    }>({ account_label: '', file: null });

    return (
        <form
            noValidate
            className="grid items-start gap-4 rounded-lg border bg-card p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                submit(BankStatementController.store(), {
                    forceFormData: true,
                    onError: () => focusFirstError(element),
                });
            }}
        >
            <Field
                id="account_label"
                label="Bank account"
                optional
                error={errors.account_label}
                hint="A name you will recognize, such as BDO Savings, the same for every statement of the account. Leave it empty when the file holds the account number: the name then becomes Account and its last 4 digits."
            >
                {(control) => (
                    <>
                        <Input
                            {...control}
                            list="known-accounts"
                            value={data.account_label}
                            maxLength={100}
                            autoComplete="off"
                            onChange={(event) => {
                                clearErrors('account_label');
                                setData('account_label', event.target.value);
                            }}
                        />
                        <datalist id="known-accounts">
                            {accounts.map((account) => (
                                <option key={account} value={account} />
                            ))}
                        </datalist>
                    </>
                )}
            </Field>
            <Field
                id="file"
                label="Statement file from the bank"
                error={errors.file}
                hint={`CSV, Excel (.xlsx) or PDF, up to 2 MB and ${maxRows.toLocaleString('en-US')} rows. Upload it as the bank gives it. The CSV holds the reference number of every transaction; the PDF does not.`}
            >
                {(control) => (
                    <Input
                        {...control}
                        type="file"
                        accept=".xlsx,.csv,.pdf"
                        className="cursor-pointer file:mr-3 file:cursor-pointer"
                        onChange={(event) => {
                            clearErrors('file');
                            setData('file', event.target.files?.[0] ?? null);
                        }}
                    />
                )}
            </Field>
            <Button
                type="submit"
                className="lg:mt-5.5"
                disabled={processing || !data.file}
            >
                {processing ? <Spinner /> : <Upload />}
                Upload bank statement
            </Button>
        </form>
    );
}

function StatementList({ statements }: { statements: Statement[] }) {
    const [deleting, setDeleting] = useState<Statement | null>(null);
    const [isOpen, setIsOpen] = useState(false);

    if (statements.length === 0) {
        return (
            <EmptyState title="No statements uploaded yet">
                After the first upload, the statements are listed here with
                their period and number of transactions.
            </EmptyState>
        );
    }

    return (
        <>
            <div className="overflow-x-auto rounded-lg border bg-card">
                <table
                    aria-label="Uploaded statements"
                    className="w-full text-sm"
                >
                    <thead className="border-b text-left text-muted-foreground">
                        <tr>
                            {[
                                'Bank account',
                                'Period',
                                'File',
                                'Added',
                                'Already uploaded',
                                'Duplicate reference',
                                'Uploaded',
                            ].map((heading) => (
                                <th
                                    key={heading}
                                    scope="col"
                                    className="px-4 py-2.5 font-medium whitespace-nowrap"
                                >
                                    {heading}
                                </th>
                            ))}
                            <th scope="col">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {statements.map((statement) => (
                            <tr
                                key={statement.id}
                                className="hover:bg-muted/40"
                            >
                                <td className="px-4 py-2.5 font-medium">
                                    {statement.account}
                                </td>
                                <td className="px-4 py-2.5 whitespace-nowrap">
                                    {statement.period_start &&
                                        statement.period_end &&
                                        formatRange(
                                            statement.period_start.slice(0, 10),
                                            statement.period_end.slice(0, 10),
                                        )}
                                </td>
                                <td className="px-4 py-2.5 wrap-anywhere text-muted-foreground">
                                    {statement.type && (
                                        <span className="mr-2 rounded border px-1.5 py-0.5 text-xs font-medium text-foreground">
                                            {statement.type}
                                        </span>
                                    )}
                                    {statement.file}
                                </td>
                                <td className="px-4 py-2.5 tabular-nums">
                                    {statement.rows.toLocaleString('en-US')}
                                </td>
                                <td className="px-4 py-2.5 tabular-nums">
                                    {statement.skipped.toLocaleString('en-US')}
                                </td>
                                <td className="px-4 py-2.5 tabular-nums">
                                    {statement.flagged > 0 ? (
                                        <Link
                                            href={transactions({
                                                query: {
                                                    statement: statement.id,
                                                    flagged: 1,
                                                },
                                            })}
                                            className="font-medium text-gold-ink underline underline-offset-4"
                                        >
                                            {statement.flagged}
                                        </Link>
                                    ) : (
                                        0
                                    )}
                                </td>
                                <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                    {statement.uploaded_on &&
                                        formatShortDate(statement.uploaded_on)}
                                    {statement.uploaded_at &&
                                        `, ${statement.uploaded_at}`}
                                    , {statement.uploaded_by}
                                </td>
                                <td className="w-px px-3 py-1.5 whitespace-nowrap">
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link
                                            href={transactions({
                                                query: {
                                                    statement: statement.id,
                                                },
                                            })}
                                        >
                                            View transactions
                                        </Link>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            setDeleting(statement);
                                            setIsOpen(true);
                                        }}
                                    >
                                        Delete
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {deleting && (
                <ConfirmDelete
                    open={isOpen}
                    onOpenChange={setIsOpen}
                    name={`the ${deleting.account} statement`}
                    url={destroy.url(deleting.id)}
                >
                    Its {deleting.rows.toLocaleString('en-US')} transactions are
                    deleted too, with their statuses and remarks. You cannot
                    undo this.
                </ConfirmDelete>
            )}
        </>
    );
}

/** The step between upload and import for a PDF: what was read from it. */
function PdfPreview({ upload }: { upload: UploadedPdf }) {
    const { file, account, lines, withoutReference } = upload;
    const [busy, setBusy] = useState<'import' | 'cancel' | null>(null);
    const options = (action: 'import' | 'cancel') => ({
        onStart: () => setBusy(action),
        onFinish: () => setBusy(null),
    });

    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border bg-card px-5 py-4">
                <div className="min-w-0">
                    <h2 className="font-medium wrap-anywhere">
                        {file} for {account}: {lines.length}{' '}
                        {lines.length === 1 ? 'transaction' : 'transactions'}
                        {upload.periodStart &&
                            upload.periodEnd &&
                            `, ${formatRange(upload.periodStart, upload.periodEnd)}`}
                    </h2>
                    <p className="mt-1 text-sm tabular-nums">
                        Money in ₱{money.format(Number(upload.totalIn))}. Money
                        out ₱{money.format(Number(upload.totalOut))}.
                    </p>
                    {withoutReference > 0 && (
                        <p className="mt-1 max-w-[90ch] text-sm text-muted-foreground">
                            {withoutReference} of these have no reference
                            number, because the PDF does not print one. They can
                            only be found by amount, date and description. The
                            CSV export of the same days has the reference number
                            of every transaction, and can be uploaded before or
                            after this file without doubling the lines.
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy !== null}
                        onClick={() =>
                            router.delete(
                                BankStatementController.cancel.url(),
                                options('cancel'),
                            )
                        }
                    >
                        {busy === 'cancel' && <Spinner />}
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        disabled={busy !== null}
                        onClick={() =>
                            router.post(
                                BankStatementController.import.url(),
                                upload.mapping,
                                options('import'),
                            )
                        }
                    >
                        {busy === 'import' && <Spinner />}
                        Import {lines.length}{' '}
                        {lines.length === 1 ? 'transaction' : 'transactions'}
                    </Button>
                </div>
            </div>
            <div className="overflow-x-auto rounded-lg border bg-card">
                <table
                    aria-label="Transactions read from the PDF"
                    className="w-full text-sm"
                >
                    <thead className="border-b text-left text-muted-foreground">
                        <tr>
                            {[
                                'Date',
                                'From or to',
                                'Description',
                                'Reference no.',
                            ].map((heading) => (
                                <th
                                    key={heading}
                                    scope="col"
                                    className="px-3 py-2 font-medium whitespace-nowrap"
                                >
                                    {heading}
                                </th>
                            ))}
                            <th
                                scope="col"
                                className="px-3 py-2 text-right font-medium whitespace-nowrap"
                            >
                                Money out
                            </th>
                            <th
                                scope="col"
                                className="px-3 py-2 text-right font-medium whitespace-nowrap"
                            >
                                Money in
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {lines.map((line, number) => (
                            // The rows have no id yet, and never change place.
                            // oxlint-disable-next-line react/no-array-index-key
                            <tr key={number}>
                                <td className="px-3 py-1.5 whitespace-nowrap tabular-nums">
                                    {formatShortDate(line.date)}
                                </td>
                                <td className="px-3 py-1.5">
                                    {line.counterparty}
                                </td>
                                <td className="px-3 py-1.5">
                                    {line.description}
                                </td>
                                <td className="px-3 py-1.5 tabular-nums">
                                    {line.reference ?? (
                                        <span className="text-muted-foreground">
                                            None in the PDF
                                        </span>
                                    )}
                                </td>
                                <td className="px-3 py-1.5 text-right whitespace-nowrap tabular-nums">
                                    {Number(line.debit) > 0 &&
                                        money.format(Number(line.debit))}
                                </td>
                                <td className="px-3 py-1.5 text-right font-medium whitespace-nowrap tabular-nums">
                                    {Number(line.credit) > 0 &&
                                        money.format(Number(line.credit))}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

/** The step between upload and import: which column is which. */
function Columns({ upload }: { upload: UploadedFile }) {
    const { file, account, rows, columnCount, isSaved, hasOtherColumns } =
        upload;
    const { data, setData, submit, errors, processing } = useForm<Mapping>(
        upload.mapping,
    );
    const [cancelling, setCancelling] = useState(false);
    const problems = [...new Set(Object.values(errors))];

    const names =
        rows.find(({ line }) => line === data.header_row)?.cells ?? [];
    const columnOptions: SelectOption[] = Array.from(
        { length: columnCount },
        (_, column) => ({
            value: String(column),
            label: `${letter(column)}: ${names[column] || 'no name'}`,
        }),
    );
    const fieldOf = (column: number) =>
        FIELDS.find(({ key }) => data.columns[key] === column)?.label;

    return (
        <form
            noValidate
            className="grid min-w-0 gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                submit(BankStatementController.import());
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border bg-card px-5 py-4">
                <div className="min-w-0">
                    <h2 className="font-medium wrap-anywhere">
                        {file} for {account}
                    </h2>
                    <p className="mt-1 max-w-[80ch] text-sm text-muted-foreground">
                        {isSaved
                            ? `These are the columns you saved for ${account}. Look over the preview, then import.`
                            : hasOtherColumns
                              ? `This file has different columns from the last one saved for ${account}, so the columns were picked again from this file. Check them, then import. Importing saves this setup for ${account} in place of the old one.`
                              : `The columns were matched by their names. Correct any that are wrong, then import. The setup is saved for ${account}, so its next statement only needs a look.`}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing || cancelling}
                        onClick={() =>
                            router.delete(
                                BankStatementController.cancel.url(),
                                {
                                    onStart: () => setCancelling(true),
                                    onFinish: () => setCancelling(false),
                                },
                            )
                        }
                    >
                        {cancelling && <Spinner />}
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing || cancelling}>
                        {processing && <Spinner />}
                        Import transactions
                    </Button>
                </div>
            </div>

            {problems.length > 0 && (
                <ul
                    role="alert"
                    className="grid gap-1 rounded-lg border border-destructive/40 px-5 py-3 text-sm text-destructive-foreground"
                >
                    {problems.map((problem) => (
                        <li key={problem}>{problem}</li>
                    ))}
                </ul>
            )}

            <div className="grid gap-x-4 gap-y-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                <Field
                    id="header_row"
                    label="Row with the column names"
                    className={FIT}
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={String(data.header_row)}
                            onValueChange={(value) =>
                                setData('header_row', Number(value))
                            }
                            options={rows.map(({ line, cells }) => ({
                                value: String(line),
                                label: `Row ${line}: ${cells.filter(Boolean).join(', ').slice(0, 60)}`,
                            }))}
                        />
                    )}
                </Field>
                <Field
                    id="date_order"
                    label="Dates are written"
                    className={FIT}
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={data.date_order}
                            onValueChange={(value) =>
                                setData(
                                    'date_order',
                                    value === 'dmy' ? 'dmy' : 'mdy',
                                )
                            }
                            options={[
                                {
                                    value: 'mdy',
                                    label: 'Month first: 12/31/2026',
                                },
                                {
                                    value: 'dmy',
                                    label: 'Day first: 31/12/2026',
                                },
                            ]}
                        />
                    )}
                </Field>
                {FIELDS.map(({ key, label }) => (
                    <Field
                        key={key}
                        id={`column-${key}`}
                        label={label}
                        className={FIT}
                        hint={
                            key === 'amount'
                                ? 'Only for a file without separate debit and credit columns. Money out is the negative amounts, unless a column says Credit or Debit.'
                                : key === 'indicator'
                                  ? 'The column that says Credit or Debit for the one amount column.'
                                  : undefined
                        }
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={String(data.columns[key] ?? NONE)}
                                onValueChange={(value) =>
                                    setData('columns', {
                                        ...data.columns,
                                        [key]:
                                            value === NONE
                                                ? null
                                                : Number(value),
                                    })
                                }
                                options={[
                                    ...(key === 'date'
                                        ? []
                                        : [
                                              {
                                                  value: NONE,
                                                  label: 'Not in this file',
                                              },
                                          ]),
                                    ...columnOptions,
                                ]}
                            />
                        )}
                    </Field>
                ))}
            </div>

            <div className="grid min-w-0 gap-2">
                <h2 className="text-sm font-medium">First rows of the file</h2>
                <div className="overflow-x-auto rounded-lg border bg-card">
                    <table className="w-full text-sm">
                        <thead className="border-b text-left">
                            <tr>
                                <th
                                    scope="col"
                                    className="px-3 py-2 font-medium text-muted-foreground"
                                >
                                    Row
                                </th>
                                {Array.from(
                                    { length: columnCount },
                                    (_, column) => (
                                        <th
                                            key={column}
                                            scope="col"
                                            className="px-3 py-2 font-medium whitespace-nowrap"
                                        >
                                            <span className="text-muted-foreground">
                                                {letter(column)}
                                            </span>
                                            {fieldOf(column) && (
                                                <span className="ml-2 rounded bg-primary px-1.5 py-0.5 text-xs text-primary-foreground">
                                                    {fieldOf(column)}
                                                </span>
                                            )}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.map(({ line, cells }) => (
                                <tr
                                    key={line}
                                    className={cn(
                                        line < data.header_row &&
                                            'text-muted-foreground/70',
                                        line === data.header_row &&
                                            'bg-muted font-medium',
                                    )}
                                >
                                    <td className="px-3 py-1.5 text-muted-foreground tabular-nums">
                                        {line}
                                    </td>
                                    {cells.map((cell, column) => (
                                        <td
                                            key={column}
                                            className="max-w-80 truncate px-3 py-1.5 whitespace-nowrap"
                                        >
                                            {cell}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="text-sm text-muted-foreground">
                    Rows above the column names are not imported. Neither are
                    rows without a date or an amount, such as an opening or
                    closing balance.
                </p>
            </div>
        </form>
    );
}

BankStatements.layout = {
    breadcrumbs: [
        { title: 'Bank Record', href: transactions() },
        { title: 'Upload statement', href: index() },
    ],
};
