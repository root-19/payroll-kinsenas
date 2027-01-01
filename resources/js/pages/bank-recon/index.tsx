import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    ImageUp,
    Paperclip,
    Search,
    TriangleAlert,
    Upload,
} from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import { toast } from 'sonner';
import { EmptyState } from '@/components/data/empty-state';
import { SelectInput } from '@/components/data/field';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { ListState } from '@/hooks/use-list-state';
import { useListState } from '@/hooks/use-list-state';
import { formatRange, formatShortDate } from '@/lib/dates';
import { RECEIPT_TEXT } from '@/lib/receipt-messages';
import { cn } from '@/lib/utils';
import { index } from '@/routes/bank-recon';
import {
    destroy as removeReceipt,
    store as attachReceipt,
} from '@/routes/bank-recon/receipts';
import { index as statementsPage } from '@/routes/bank-recon/statements';
import { history, update } from '@/routes/bank-recon/transactions';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Status = 'open' | 'used' | 'done';

type Row = {
    id: number;
    date: string;
    account: string;
    reference: string | null;
    description: string | null;
    /** Who the money came from or went to, when the file says so. */
    counterparty: string | null;
    /** A PDF prints no reference number. */
    is_from_pdf: boolean;
    debit: string;
    credit: string;
    balance: string | null;
    status: Status;
    remarks: string | null;
    changed_by: string | null;
    changed_at: string | null;
    /** The earliest line that already had this reference number. */
    duplicate_of: Earlier | null;
    /** True when a later line came with the reference number of this one. */
    is_repeated: boolean;
    /** Receipt pictures attached to the line as proof. */
    receipts: { id: number; url: string; by: string; at: string | null }[];
};

type Earlier = {
    id: number;
    date: string;
    account: string;
    reference: string | null;
    debit: string;
    credit: string;
    status: Status;
    remarks: string | null;
    changed_by: string | null;
    changed_at: string | null;
};

/** What the upload of one statement did. */
type StatementResult = {
    id: number;
    account: string;
    period_start: string | null;
    period_end: string | null;
    is_pdf: boolean;
    added: number;
    skipped: number;
    skipped_marked: number;
    /** Lines of an earlier PDF that got their reference from this file. */
    matched: number;
    flagged: number;
};

type HistoryEntry = {
    id: number;
    event: string;
    description: string;
    user: string;
    at: string;
};

type Summary = {
    status: Status;
    label: string;
    count: number;
    debit: string;
    credit: string;
};

type Props = {
    transactions: Paginated<Row>;
    /** Per status, for the search and filters but not the status filter. */
    summary: Summary[];
    /** Lines with a duplicate reference, whatever their status. */
    flaggedCount: number;
    /** Set when the list shows one statement. */
    statement: StatementResult | null;
    hasTransactions: boolean;
    accounts: SelectOption[];
    statements: SelectOption[];
    statuses: SelectOption[];
    filters: ListFilters;
};

/** Radix selects cannot hold an empty value, so "all" stands for no filter. */
const ALL = 'all';

const money = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** Blank for zero, as on a bank statement. */
const amount = (value: string | null): string =>
    value === null || Number(value) === 0 ? '' : money.format(Number(value));

/** Row colours, the way the rows were highlighted in the spreadsheet. */
const TINT: Record<Status, string> = {
    open: '',
    used: 'bg-primary/15',
    done: 'bg-muted text-muted-foreground',
};

const PRESSED: Record<Status, string> = {
    open: 'bg-background text-foreground shadow-xs ring-1 ring-input',
    used: 'bg-primary text-primary-foreground',
    done: 'bg-foreground text-background',
};

/** Sent with every change of a row, so only the list is loaded again. */
const reload = {
    preserveScroll: true,
    preserveState: true,
    only: ['transactions', 'summary', 'flaggedCount'],
};

/** Loaded on the first click: the reader is heavy and not always needed. */
const ReceiptPanel = lazy(
    () => import('@/components/bank-recon/receipt-panel'),
);

const isPicture = (file: File): boolean => file.type.startsWith('image/');

export default function BankRecon({
    transactions,
    summary,
    flaggedCount,
    statement,
    hasTransactions,
    accounts,
    statements,
    statuses,
    filters,
}: Props) {
    const list = useListState(filters);
    // The pictures the receipt panel opens with, or null while it is closed.
    const [pictures, setPictures] = useState<File[] | null>(null);

    return (
        <>
            <Head title="Bank Record" />
            <Page
                title="Bank Record"
                description="Find a bank transaction by its reference number or amount, mark it Used or Done, and write who it was from in Remarks."
                actions={
                    <>
                        {hasTransactions && (
                            <Button
                                type="button"
                                variant="outline"
                                aria-label="Upload receipt pictures"
                                title="Upload receipt pictures"
                                onClick={() => setPictures([])}
                            >
                                <ImageUp />
                                <span className="max-sm:hidden">
                                    Upload receipt pictures
                                </span>
                            </Button>
                        )}
                        <Button asChild>
                            <Link
                                href={statementsPage()}
                                aria-label="Upload bank statement"
                                title="Upload bank statement"
                            >
                                <Upload />
                                <span className="max-sm:hidden">
                                    Upload bank statement
                                </span>
                            </Link>
                        </Button>
                    </>
                }
            >
                {hasTransactions ? (
                    <>
                        {statement && (
                            <UploadResult statement={statement} list={list} />
                        )}
                        <StatusSummary
                            summary={summary}
                            flaggedCount={flaggedCount}
                            list={list}
                        />
                        <div
                            className="flex flex-wrap items-center gap-2"
                            role="search"
                        >
                            <div className="relative w-full md:w-96">
                                <Search
                                    className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    type="search"
                                    autoFocus
                                    value={list.search}
                                    onChange={(event) =>
                                        list.setSearch(event.target.value)
                                    }
                                    placeholder="Reference number or amount, such as 1,500"
                                    aria-label="Search by reference number or amount"
                                    maxLength={100}
                                    className="pl-9"
                                />
                            </div>
                            <Filter
                                list={list}
                                name="status"
                                label="Status"
                                allLabel="Any status"
                                options={statuses}
                            />
                            {accounts.length > 1 && (
                                <Filter
                                    list={list}
                                    name="account"
                                    label="Bank account"
                                    allLabel="All accounts"
                                    options={accounts}
                                />
                            )}
                            <Filter
                                list={list}
                                name="statement"
                                label="Statement"
                                allLabel="All statements"
                                options={statements}
                            />
                            <DateFilter list={list} name="from" label="From" />
                            <DateFilter list={list} name="to" label="To" />
                            <Button
                                type="button"
                                variant="outline"
                                aria-pressed={list.values.flagged === '1'}
                                className="aria-pressed:border-gold-ink aria-pressed:bg-primary/15"
                                onClick={() =>
                                    list.setFilter(
                                        'flagged',
                                        list.values.flagged === '1'
                                            ? null
                                            : '1',
                                    )
                                }
                            >
                                <TriangleAlert className="text-gold-ink" />
                                Duplicate reference only
                            </Button>
                            {list.isFiltered && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={list.clear}
                                >
                                    Clear
                                </Button>
                            )}
                            {list.loading && (
                                <Spinner className="text-muted-foreground" />
                            )}
                        </div>
                        {transactions.total === 0 ? (
                            <EmptyState
                                title="No transactions match your search or filters"
                                actions={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={list.clear}
                                    >
                                        Clear search and filters
                                    </Button>
                                }
                            >
                                An amount has to match to the centavo. A
                                reference number can be typed in part.
                            </EmptyState>
                        ) : (
                            <>
                                <Transactions
                                    rows={transactions.data}
                                    showAccount={accounts.length > 1}
                                    loading={list.loading}
                                    onPictures={setPictures}
                                />
                                <Pages records={transactions} list={list} />
                            </>
                        )}
                    </>
                ) : (
                    <EmptyState
                        title="No bank transactions yet"
                        actions={
                            <Button asChild>
                                <Link href={statementsPage()}>
                                    <Upload />
                                    Upload bank statement
                                </Link>
                            </Button>
                        }
                    >
                        Upload the statement file from your bank as it is. Its
                        transactions are listed here, ready to search and mark.
                    </EmptyState>
                )}
            </Page>
            {pictures && (
                <Suspense fallback={null}>
                    <ReceiptPanel
                        files={pictures}
                        onClose={() => {
                            setPictures(null);
                            router.reload({ only: reload.only });
                        }}
                    />
                </Suspense>
            )}
        </>
    );
}

/** Counts and totals per status. A click shows only that status. */
function StatusSummary({
    summary,
    flaggedCount,
    list,
}: {
    summary: Summary[];
    flaggedCount: number;
    list: ListState;
}) {
    const isFlaggedOnly = list.values.flagged === '1';

    return (
        <div className="grid overflow-hidden rounded-lg border bg-card max-lg:divide-y lg:grid-cols-[repeat(3,minmax(0,1fr))_auto] lg:divide-x">
            {summary.map(({ status, label, count, debit, credit }) => {
                const isOn = list.values.status === status;

                return (
                    <button
                        key={status}
                        type="button"
                        aria-pressed={isOn}
                        onClick={() =>
                            list.setFilter('status', isOn ? null : status)
                        }
                        className={cn(
                            'flex flex-wrap items-baseline gap-x-4 gap-y-0.5 border-b-2 border-b-transparent px-4 py-2.5 text-left text-sm outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                            isOn && 'border-b-primary bg-primary/10',
                        )}
                    >
                        <span className="flex items-center gap-2 font-medium">
                            <span
                                className={cn(
                                    'size-2.5 rounded-full border border-input',
                                    status === 'used' && 'bg-primary',
                                    status === 'done' && 'bg-foreground',
                                )}
                                aria-hidden="true"
                            />
                            {label}
                            <span className="tabular-nums">{count}</span>
                        </span>
                        <span className="text-muted-foreground tabular-nums">
                            In ₱{money.format(Number(credit))}
                        </span>
                        <span className="text-muted-foreground tabular-nums">
                            Out ₱{money.format(Number(debit))}
                        </span>
                    </button>
                );
            })}
            <button
                type="button"
                aria-pressed={isFlaggedOnly}
                onClick={() =>
                    list.setFilter('flagged', isFlaggedOnly ? null : '1')
                }
                className={cn(
                    'flex items-center gap-2 border-b-2 border-b-transparent px-4 py-2.5 text-left text-sm font-medium outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                    isFlaggedOnly && 'border-b-primary bg-primary/10',
                )}
            >
                <TriangleAlert
                    className="size-4 text-gold-ink"
                    aria-hidden="true"
                />
                Duplicate reference
                <span className="tabular-nums">{flaggedCount}</span>
            </button>
        </div>
    );
}

/** The three numbers of an upload, above the lines of its statement. */
function UploadResult({
    statement,
    list,
}: {
    statement: StatementResult;
    list: ListState;
}) {
    const { account, period_start, period_end, added, skipped, flagged } =
        statement;

    return (
        <p className="rounded-lg border bg-card px-4 py-2.5 text-sm">
            <span className="font-medium">
                {account}
                {period_start &&
                    period_end &&
                    `, ${formatRange(period_start.slice(0, 10), period_end.slice(0, 10))}`}
                :
            </span>{' '}
            {added} {added === 1 ? 'line' : 'lines'} added. {skipped} skipped as
            already uploaded
            {skipped > 0 &&
                ` (${statement.skipped_marked} already Used or Done)`}
            .{' '}
            {statement.matched > 0 &&
                `${statement.matched} matched to lines already uploaded from a PDF; their reference numbers are filled in. `}
            {flagged === 0 ? (
                'No duplicate references.'
            ) : (
                <>
                    {flagged} flagged as Duplicate reference.{' '}
                    {list.values.flagged !== '1' && (
                        <button
                            type="button"
                            className="font-medium text-gold-ink underline underline-offset-4"
                            onClick={() => list.setFilter('flagged', '1')}
                        >
                            Show the flagged {flagged === 1 ? 'line' : 'lines'}
                        </button>
                    )}
                </>
            )}
            {statement.is_pdf && (
                <span className="mt-1 block text-muted-foreground">
                    This statement came from a PDF. Its lines without a
                    reference number can only be found by amount, date and
                    description. The CSV export of the same days has the
                    reference number for all of them.
                </span>
            )}
        </p>
    );
}

/**
 * The warning on a line whose reference number was already in the system. A
 * click shows the earlier line. It says nothing about the status: that stays
 * for the user to set.
 */
function DuplicateReference({ earlier }: { earlier: Earlier }) {
    const isOut = Number(earlier.debit) > 0;
    const facts = [
        ['Date', formatShortDate(earlier.date.slice(0, 10))],
        ['Bank account', earlier.account],
        [
            isOut ? 'Money out' : 'Money in',
            `₱${amount(isOut ? earlier.debit : earlier.credit) || '0.00'}`,
        ],
        ['Status', earlier.status[0].toUpperCase() + earlier.status.slice(1)],
        ['Remarks', earlier.remarks ?? 'None'],
        [
            'Marked by',
            earlier.changed_by && earlier.changed_at
                ? `${earlier.changed_by}, ${earlier.changed_at}`
                : 'Not marked yet',
        ],
    ];

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    title="This reference number was already in an earlier line. Click to see it."
                    className="mt-0.5 inline-flex items-center gap-1 rounded border border-gold-ink bg-background px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-gold-ink outline-none hover:bg-primary/15 focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <TriangleAlert className="size-3" aria-hidden="true" />
                    Duplicate reference
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-80 p-3 text-sm">
                <p className="font-medium">
                    This reference was already on an earlier line
                </p>
                <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                    {facts.map(([term, value]) => (
                        <div key={term} className="contents">
                            <dt className="text-muted-foreground">{term}</dt>
                            <dd className="wrap-anywhere">{value}</dd>
                        </div>
                    ))}
                </dl>
                {earlier.reference && (
                    <Link
                        href={index({ query: { search: earlier.reference } })}
                        className="mt-3 inline-block font-medium text-gold-ink underline underline-offset-4"
                    >
                        Show both lines
                    </Link>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Filter({
    list,
    name,
    label,
    allLabel,
    options,
}: {
    list: ListState;
    name: string;
    label: string;
    allLabel: string;
    options: SelectOption[];
}) {
    return (
        <SelectInput
            aria-label={label}
            className="w-auto max-w-full min-w-36 max-sm:flex-1"
            value={list.values[name] ?? ALL}
            onValueChange={(value) =>
                list.setFilter(name, value === ALL ? null : value)
            }
            options={[{ value: ALL, label: allLabel }, ...options]}
        />
    );
}

function DateFilter({
    list,
    name,
    label,
}: {
    list: ListState;
    name: string;
    label: string;
}) {
    return (
        <label className="flex items-center gap-2 text-sm text-muted-foreground">
            {label}
            <Input
                type="date"
                className="w-auto text-foreground"
                value={list.values[name] ?? ''}
                onChange={(event) =>
                    list.setFilter(name, event.target.value || null)
                }
            />
        </label>
    );
}

function Transactions({
    rows,
    showAccount,
    loading,
    onPictures,
}: {
    rows: Row[];
    showAccount: boolean;
    loading: boolean;
    /** Receipt pictures dropped on the table open the panel. */
    onPictures: (files: File[]) => void;
}) {
    const heading = 'px-3 py-2 font-medium whitespace-nowrap';

    return (
        <div
            className="overflow-x-auto rounded-lg border bg-card"
            onDragOver={(event) => {
                if (event.dataTransfer.types.includes('Files')) {
                    event.preventDefault();
                }
            }}
            onDrop={(event) => {
                const dropped = [...event.dataTransfer.files].filter(isPicture);

                if (dropped.length > 0) {
                    event.preventDefault();
                    onPictures(dropped);
                }
            }}
        >
            <table
                aria-label="Bank transactions"
                aria-busy={loading}
                className={cn(
                    'w-full text-sm transition-opacity',
                    loading && 'opacity-60',
                )}
            >
                <thead className="border-b text-left text-muted-foreground">
                    <tr>
                        <th scope="col" className={heading}>
                            Date
                        </th>
                        <th scope="col" className={heading}>
                            Reference no.
                        </th>
                        <th scope="col" className={heading}>
                            Description
                        </th>
                        <th scope="col" className={cn(heading, 'text-right')}>
                            Money out
                        </th>
                        <th scope="col" className={cn(heading, 'text-right')}>
                            Money in
                        </th>
                        <th scope="col" className={cn(heading, 'text-right')}>
                            Balance
                        </th>
                        <th scope="col" className={heading}>
                            Status
                        </th>
                        <th scope="col" className={cn(heading, 'w-1/4')}>
                            Remarks
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row) => (
                        <TransactionRow
                            key={row.id}
                            row={row}
                            showAccount={showAccount}
                        />
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function TransactionRow({
    row,
    showAccount,
}: {
    row: Row;
    showAccount: boolean;
}) {
    // Shown at once, while the server saves the click.
    const [clicked, setClicked] = useState<Status | null>(null);
    const status = clicked ?? row.status;
    const cell = 'px-3 py-1.5 align-middle';

    const setStatus = (next: Status) => {
        if (next === status) {
            return;
        }

        setClicked(next);
        router.patch(
            update.url(row.id),
            { status: next },
            { ...reload, onFinish: () => setClicked(null) },
        );
    };

    return (
        <tr className={cn('transition-colors', TINT[status])}>
            <td className={cn(cell, 'whitespace-nowrap tabular-nums')}>
                {formatShortDate(row.date)}
            </td>
            <td className={cn(cell, 'font-medium text-foreground')}>
                <span className="block wrap-anywhere">{row.reference}</span>
                {!row.reference && row.is_from_pdf && (
                    <span
                        className="block text-xs font-normal text-muted-foreground"
                        title="The PDF prints no reference number. The CSV export of the same days fills it in."
                    >
                        No reference (PDF)
                    </span>
                )}
                {row.duplicate_of && (
                    <DuplicateReference earlier={row.duplicate_of} />
                )}
                {row.is_repeated && row.reference && (
                    <Link
                        href={index({ query: { search: row.reference } })}
                        className="block text-xs font-normal text-gold-ink underline-offset-4 hover:underline"
                    >
                        Reference repeated in a later upload
                    </Link>
                )}
            </td>
            <td className={cn(cell, 'min-w-48')}>
                {row.description}
                {row.counterparty && row.counterparty !== row.description && (
                    <span className="block text-xs text-muted-foreground">
                        {row.counterparty}
                    </span>
                )}
                {showAccount && (
                    <span className="block text-xs text-muted-foreground">
                        {row.account}
                    </span>
                )}
            </td>
            <td
                className={cn(
                    cell,
                    'text-right whitespace-nowrap tabular-nums',
                )}
            >
                {amount(row.debit)}
            </td>
            <td
                className={cn(
                    cell,
                    'text-right font-medium whitespace-nowrap text-foreground tabular-nums',
                )}
            >
                {amount(row.credit)}
            </td>
            <td
                className={cn(
                    cell,
                    'text-right whitespace-nowrap text-muted-foreground tabular-nums',
                )}
            >
                {amount(row.balance)}
            </td>
            <td className={cn(cell, 'whitespace-nowrap')}>
                <div
                    role="group"
                    aria-label={`Status of ${row.reference ?? row.description ?? 'this transaction'}`}
                    title={
                        row.changed_by && row.changed_at
                            ? `Last changed by ${row.changed_by}, ${row.changed_at}`
                            : undefined
                    }
                    className="inline-flex rounded-md bg-foreground/5 p-0.5"
                >
                    {(['open', 'used', 'done'] as const).map((option) => (
                        <button
                            key={option}
                            type="button"
                            aria-pressed={status === option}
                            onClick={() => setStatus(option)}
                            className={cn(
                                'h-7 rounded px-2.5 text-xs font-medium text-muted-foreground capitalize outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring',
                                status === option && PRESSED[option],
                                status === option &&
                                    option !== 'open' &&
                                    'hover:text-current',
                            )}
                        >
                            {option}
                        </button>
                    ))}
                </div>
                {row.changed_by && row.changed_at && row.status !== 'open' && (
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                        {row.changed_by}, {row.changed_at}
                    </span>
                )}
            </td>
            <td className={cn(cell, 'min-w-56')}>
                <div className="flex items-center gap-1">
                    <div className="min-w-0 flex-1">
                        <Remarks row={row} />
                    </div>
                    <RowReceipts row={row} />
                    <History row={row} />
                </div>
            </td>
        </tr>
    );
}

/**
 * The receipt pictures of a line: look at them, remove one, or attach one by
 * hand without having it read.
 */
function RowReceipts({ row }: { row: Row }) {
    const [busy, setBusy] = useState(false);
    // A picture that was read and does not clearly belong to this line.
    const [doubt, setDoubt] = useState<{
        image: File;
        /** The numbers on the picture, or null when it could not be read. */
        read: string[] | null;
    } | null>(null);
    const count = row.receipts.length;
    const name = row.reference ?? row.description ?? 'this transaction';
    const options = {
        ...reload,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    const attach = (image: File) => {
        setDoubt(null);
        router.post(
            attachReceipt.url(row.id),
            { image },
            {
                ...options,
                forceFormData: true,
                onError: (errors) =>
                    toast.error(
                        errors.image ?? 'The picture was not attached.',
                    ),
            },
        );
    };

    /** Read the picture first: it is attached at once only when it fits. */
    const choose = async (image: File) => {
        setBusy(true);
        setDoubt(null);

        try {
            const [{ readPicture }, { readReceiptText, readingFitsLine }] =
                await Promise.all([
                    import('@/lib/receipt-ocr'),
                    import('@/lib/receipt-text'),
                ]);
            const { references } = readReceiptText(await readPicture(image));

            if (readingFitsLine(references, row.reference, row.description)) {
                attach(image);
            } else {
                setDoubt({
                    image,
                    read: references.length > 0 ? references : null,
                });
                setBusy(false);
            }
        } catch {
            setDoubt({ image, read: null });
            setBusy(false);
        }
    };

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className={cn(
                        'h-7 gap-1 px-1.5 text-xs text-muted-foreground',
                        count > 0 && 'text-gold-ink',
                    )}
                    aria-label={
                        count > 0
                            ? `${count} receipt ${count === 1 ? 'picture' : 'pictures'} of ${name}`
                            : `Attach receipt picture to ${name}`
                    }
                    title={
                        count > 0
                            ? 'Receipt pictures'
                            : 'Attach receipt picture'
                    }
                >
                    <Paperclip className="size-3.5" />
                    {count > 0 && count}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] overflow-y-auto">
                <DialogHeader className="pr-6 text-left">
                    <DialogTitle className="leading-snug wrap-anywhere">
                        Receipt pictures of {name}
                    </DialogTitle>
                    <DialogDescription>
                        {count === 0
                            ? 'None yet. A picture attached here is kept with the line as proof. It does not change the status.'
                            : 'Kept with the line as proof. Removing one does not change the status.'}
                    </DialogDescription>
                </DialogHeader>
                {row.receipts.map((receipt) => (
                    <figure key={receipt.id} className="grid gap-2">
                        <a href={receipt.url} target="_blank" rel="noreferrer">
                            <img
                                src={receipt.url}
                                alt={`Receipt picture added by ${receipt.by}`}
                                className="max-h-[60svh] w-full rounded border object-contain"
                            />
                        </a>
                        <figcaption className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                            Added by {receipt.by}
                            {receipt.at && `, ${receipt.at}`}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                onClick={() =>
                                    router.delete(
                                        removeReceipt.url(receipt.id),
                                        options,
                                    )
                                }
                            >
                                Remove
                            </Button>
                        </figcaption>
                    </figure>
                ))}
                <label className="grid gap-1.5 text-sm font-medium">
                    Attach receipt picture
                    <Input
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        disabled={busy}
                        className="cursor-pointer font-normal file:mr-3 file:cursor-pointer"
                        onChange={(event) => {
                            const image = event.target.files?.[0];
                            event.target.value = '';

                            if (image) {
                                void choose(image);
                            }
                        }}
                    />
                    <span className="flex items-center gap-2 font-normal text-muted-foreground">
                        {busy && <Spinner />}
                        {busy
                            ? 'Reading the picture'
                            : 'PNG, JPG or WEBP, up to 5 MB. The picture is read first, to check that it belongs to this line.'}
                    </span>
                </label>
                {doubt && (
                    <div
                        role="alert"
                        className="grid gap-2 rounded-md border-2 border-gold-ink bg-primary/10 p-3 text-sm"
                    >
                        <p className="font-medium">
                            {doubt.read
                                ? RECEIPT_TEXT.otherLine
                                : RECEIPT_TEXT.unreadOnRow}
                        </p>
                        {doubt.read && (
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                                <dt className="text-muted-foreground">
                                    On the picture
                                </dt>
                                <dd className="wrap-anywhere">
                                    {doubt.read.join(', ')}
                                </dd>
                                <dt className="text-muted-foreground">
                                    On this line
                                </dt>
                                <dd className="wrap-anywhere">
                                    {[row.reference, row.description]
                                        .filter(Boolean)
                                        .join(', ') || 'No reference'}
                                </dd>
                            </dl>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => attach(doubt.image)}
                            >
                                {doubt.read ? 'Attach anyway' : 'Attach'}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setDoubt(null)}
                            >
                                Cancel
                            </Button>
                        </div>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

/**
 * Everything that happened to a line, newest first. Loaded when it is opened,
 * in a dialog over the list, so the search and the place in it stay.
 */
function History({ row }: { row: Row }) {
    const [entries, setEntries] = useState<HistoryEntry[] | null>(null);

    const load = async (isOpen: boolean) => {
        if (!isOpen) {
            return;
        }

        setEntries(null);

        try {
            const response = await fetch(history.url(row.id), {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setEntries((await response.json()) as HistoryEntry[]);
        } catch {
            setEntries([]);
            toast.error('The history did not load. Try again.');
        }
    };

    return (
        <Dialog onOpenChange={(isOpen) => void load(isOpen)}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="h-7 px-2 text-xs text-muted-foreground"
                    aria-label={`History of ${row.reference ?? row.description ?? 'this transaction'}`}
                >
                    History
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85svh] overflow-y-auto">
                <DialogHeader className="pr-6 text-left">
                    <DialogTitle className="leading-snug wrap-anywhere">
                        History of {row.reference ?? row.description}
                    </DialogTitle>
                    <DialogDescription>
                        {formatShortDate(row.date.slice(0, 10))}, ₱
                        {amount(Number(row.debit) > 0 ? row.debit : row.credit)}{' '}
                        {Number(row.debit) > 0 ? 'out' : 'in'}. Times are in
                        Philippine time.
                    </DialogDescription>
                </DialogHeader>
                {entries === null ? (
                    <Spinner className="text-muted-foreground" />
                ) : entries.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing was recorded for this line. History is kept from
                        the day this feature was added.
                    </p>
                ) : (
                    <ol className="grid gap-3 text-sm">
                        {entries.map((entry) => (
                            <li
                                key={entry.id}
                                className="border-l-2 border-primary pl-3"
                            >
                                <p className="wrap-anywhere">
                                    {entry.description}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {entry.user}, {entry.at}
                                </p>
                            </li>
                        ))}
                    </ol>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Saves when the field is left or Enter is pressed. */
function Remarks({ row }: { row: Row }) {
    const saved = row.remarks ?? '';
    const [value, setValue] = useState(saved);
    const [saving, setSaving] = useState(false);

    const save = () => {
        if (value.trim() === saved) {
            setValue(saved);

            return;
        }

        router.patch(
            update.url(row.id),
            { remarks: value },
            {
                ...reload,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setValue(value.trim()),
            },
        );
    };

    return (
        <div className="relative">
            <Input
                value={value}
                onChange={(event) => setValue(event.target.value)}
                onBlur={save}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.currentTarget.blur();
                    }

                    if (event.key === 'Escape') {
                        setValue(saved);
                    }
                }}
                maxLength={500}
                placeholder="Buyer name or note"
                aria-label={`Remarks for ${row.reference ?? row.description ?? 'this transaction'}`}
                className="h-8 border-transparent bg-transparent text-foreground shadow-none placeholder:text-muted-foreground/60 hover:border-input focus-visible:bg-background md:text-sm"
            />
            {saving && (
                <Spinner className="absolute top-2 right-2 text-muted-foreground" />
            )}
        </div>
    );
}

function Pages({
    records: { current_page: page, last_page: lastPage, from, to, total },
    list,
}: {
    records: Paginated<Row>;
    list: ListState;
}) {
    return (
        <nav
            aria-label="Pages of transactions"
            className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
        >
            <p aria-live="polite">
                {lastPage > 1
                    ? `${from} to ${to} of ${total} transactions`
                    : `${total} ${total === 1 ? 'transaction' : 'transactions'}`}
            </p>
            {lastPage > 1 && (
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page <= 1 || list.loading}
                        onClick={() => list.goToPage(page - 1)}
                    >
                        <ChevronLeft />
                        Previous
                    </Button>
                    <span className="px-1">
                        Page {page} of {lastPage}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page >= lastPage || list.loading}
                        onClick={() => list.goToPage(page + 1)}
                    >
                        Next
                        <ChevronRight />
                    </Button>
                </div>
            )}
        </nav>
    );
}

BankRecon.layout = {
    breadcrumbs: [{ title: 'Bank Record', href: index() }],
};
