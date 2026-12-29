import { Head, Link } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { PeriodPicker } from '@/components/attendance/period-picker';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import type { ListFilter } from '@/components/data/record-list';
import { RecordList } from '@/components/data/record-list';
import { ExportDialog } from '@/components/reports/export-dialog';
import { isNumeric, ReportCell } from '@/components/reports/report-value';
import { Button } from '@/components/ui/button';
import { useListState } from '@/hooks/use-list-state';
import { useNumbers } from '@/hooks/use-numbers';
import { formatRange } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/reports';
import type {
    ListFilters,
    Paginated,
    ReportColumn,
    ReportPeriodChoice,
    ReportRow,
    ReportValue,
    SelectOption,
} from '@/types';

type Named = { id: number; name: string };

type Props = {
    report: string;
    title: string;
    views: { key: string; label: string }[];
    view: string;
    columns: ReportColumn[];
    rows: Paginated<ReportRow>;
    totals: Record<string, ReportValue>;
    note: string | null;
    hasRecords: boolean;
    period: ReportPeriodChoice | null;
    shownFilters: string[];
    departments: Named[];
    leaveTypes: Named[];
    runs: Named[];
    statuses: SelectOption[];
    filters: ListFilters;
};

const EMPTY: Record<string, { title: string; text: string }> = {
    payroll: {
        title: 'No approved payroll yet',
        text: 'Figures show here once you approve a payroll.',
    },
    contributions: {
        title: 'No approved payroll yet',
        text: 'Contributions show here once you approve a payroll.',
    },
    employees: {
        title: 'No employees yet',
        text: 'Add your employees first. They show here right away.',
    },
    leave: {
        title: 'No leave to report yet',
        text: 'Set up balances or file a leave request first.',
    },
};

/** Keeps the capitals of names such as SSS and PhilHealth. */
const inSentence = (label: string) =>
    /^.+[A-Z]/.test(label) ? label : label.toLowerCase();

const named = (items: Named[]): SelectOption[] =>
    items.map(({ id, name }) => ({ value: String(id), label: name }));

export default function ShowReport({
    report,
    title,
    views,
    view,
    columns,
    rows,
    totals,
    note,
    hasRecords,
    period,
    shownFilters,
    departments,
    leaveTypes,
    runs,
    statuses,
    filters,
}: Props) {
    const list = useListState(filters, ['view', 'from', 'to']);
    const heading = `${title} Report`;
    const current = views.find(({ key }) => key === view);

    const privateColumn = columns.find(({ type }) => type === 'private');
    const numbers = useNumbers(
        privateColumn?.key,
        rows.data.map(({ id }) => id),
    );

    const tableColumns: Column<ReportRow>[] = columns.map((column) => ({
        key: column.key,
        header: column.label,
        sort: column.type === 'private' ? undefined : column.key,
        align: isNumeric(column) ? 'right' : undefined,
        cell: (row) => (
            <ReportCell
                column={column}
                value={row[column.key]}
                full={
                    column.type === 'private' ? numbers.shown?.[row.id] : null
                }
            />
        ),
    }));

    const listFilters: Record<string, ListFilter> = {
        department: {
            key: 'department',
            label: 'Department',
            allLabel: 'All departments',
            options: named(departments),
        },
        status: {
            key: 'status',
            label: 'Employees',
            options: [
                { value: 'current', label: 'Current staff' },
                { value: 'any', label: 'Everyone' },
                ...statuses,
            ],
        },
        leave_type: {
            key: 'leave_type',
            label: 'Leave type',
            allLabel: 'All leave types',
            options: named(leaveTypes),
        },
        run: {
            key: 'run',
            label: 'Payroll',
            allLabel: 'All payrolls',
            options: named(runs),
        },
    };

    const hasTotals = Object.keys(totals).length > 0;

    return (
        <>
            <Head title={heading} />
            <Page
                title={heading}
                description={note}
                actions={
                    <div className="flex flex-wrap gap-2 print:hidden">
                        {privateColumn && rows.data.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={numbers.loading}
                                onClick={numbers.toggle}
                            >
                                {numbers.shown ? <EyeOff /> : <Eye />}
                                {numbers.shown
                                    ? 'Hide numbers'
                                    : 'Show numbers'}
                            </Button>
                        )}
                        <ExportDialog
                            report={report}
                            title={`${title}, ${inSentence(current?.label ?? '')}`}
                            total={rows.total}
                            hasNumbers={privateColumn !== undefined}
                        />
                    </div>
                }
            >
                <nav
                    aria-label={`${title} views`}
                    className="flex flex-wrap gap-x-5 border-b text-sm print:hidden"
                >
                    {views.map(({ key, label }) => (
                        <Link
                            key={key}
                            href={show(report, { query: { view: key } })}
                            aria-current={key === view ? 'page' : undefined}
                            className={cn(
                                '-mb-px border-b-2 py-2 font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                key === view
                                    ? 'border-gold'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <p className="hidden text-sm print:block">
                    {current?.label}
                    {period && `, ${formatRange(period.start, period.end)}`}
                </p>
                {period && hasRecords && (
                    <div className="print:hidden">
                        <PeriodPicker
                            key={`${view}${period.start}${period.end}`}
                            period={period}
                            cutoffs={period.choices}
                            label="Period"
                            canChooseDates={period.kind === 'range'}
                        />
                    </div>
                )}
                <RecordList
                    key={view}
                    label="rows"
                    list={list}
                    records={rows}
                    columns={tableColumns}
                    isEmpty={
                        !hasRecords || (rows.total === 0 && !list.isFiltered)
                    }
                    searchLabel={
                        shownFilters.includes('search')
                            ? 'Search name or employee ID'
                            : undefined
                    }
                    filters={
                        hasRecords
                            ? shownFilters
                                  .filter((key) => key in listFilters)
                                  .map((key) => listFilters[key])
                            : []
                    }
                    totals={
                        hasTotals
                            ? Object.fromEntries(
                                  columns
                                      .filter(({ key }) => key in totals)
                                      .map((column) => [
                                          column.key,
                                          <ReportCell
                                              key={column.key}
                                              column={column}
                                              value={totals[column.key]}
                                          />,
                                      ]),
                              )
                            : undefined
                    }
                    empty={
                        hasRecords ? (
                            <EmptyState title="Nothing in this period">
                                Choose another period to see more.
                            </EmptyState>
                        ) : (
                            <EmptyState
                                title={
                                    view === 'loans'
                                        ? 'No loans yet'
                                        : EMPTY[report].title
                                }
                            >
                                {view === 'loans'
                                    ? 'Loans and cash advances show here once you add them.'
                                    : EMPTY[report].text}
                            </EmptyState>
                        )
                    }
                />
            </Page>
        </>
    );
}

ShowReport.layout = ({ title }: Pick<Props, 'title'>) => ({
    breadcrumbs: [
        { title: 'Reports', href: index() },
        { title, href: '#' },
    ],
});
