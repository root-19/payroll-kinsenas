import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { PeriodPicker } from '@/components/attendance/period-picker';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useListState } from '@/hooks/use-list-state';
import { exportMethod, index } from '@/routes/audit-logs';
import type {
    ListFilters,
    Paginated,
    ReportCutoff,
    ReportPeriod,
    SelectOption,
} from '@/types';

type Change = {
    label: string;
    /** Both are missing when the value is private. */
    old?: string | null;
    new?: string | null;
};

type Row = {
    id: number;
    date: string;
    time: string;
    user: string;
    action: string;
    module: string;
    description: string;
    changes: Change[];
    ip_address: string | null;
    url: string | null;
};

type Props = {
    logs: Paginated<Row>;
    /** False until the migration has been run. */
    isReady: boolean;
    period: ReportPeriod;
    periods: ReportCutoff[];
    users: SelectOption[];
    modules: SelectOption[];
    actions: SelectOption[];
    filters: ListFilters;
};

const columns: Column<Row>[] = [
    {
        key: 'date',
        header: 'Date and time',
        className: 'md:whitespace-nowrap',
        cell: ({ date, time }) => (
            <>
                {date}{' '}
                <span className="font-normal text-muted-foreground">
                    {time}
                </span>
            </>
        ),
    },
    {
        key: 'user',
        header: 'User',
        className: 'md:min-w-36',
        cell: ({ user }) => user,
    },
    {
        key: 'action',
        header: 'Action',
        className: 'md:whitespace-nowrap',
        cell: ({ action }) => action,
    },
    {
        key: 'module',
        header: 'Module',
        className: 'md:whitespace-nowrap',
        cell: ({ module }) => module,
    },
    {
        key: 'description',
        header: 'Description',
        className: 'md:w-1/2',
        cell: ({ description, changes }) => (
            <span>
                {description}
                {changes.length > 0 && (
                    <span className="block text-muted-foreground">
                        {changes.map(({ label }) => label).join(', ')}
                    </span>
                )}
            </span>
        ),
    },
];

export default function AuditLogs({
    logs,
    isReady,
    period,
    periods,
    users,
    modules,
    actions,
    filters,
}: Props) {
    const list = useListState(filters, ['from', 'to']);
    const [opened, setOpened] = useState<Row | null>(null);
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <Head title="Audit Logs" />
            <Page
                title="Audit Logs"
                description="Times are in Philippine time. Entries can’t be edited or deleted."
                actions={
                    isReady && (
                        <ExportMenu
                            isEmpty={logs.total === 0}
                            period={period}
                            filters={filters}
                        />
                    )
                }
            >
                {isReady ? (
                    <>
                        <PeriodPicker
                            key={`${period.start}${period.end}`}
                            period={period}
                            cutoffs={periods}
                            label="Period"
                        />
                        <RecordList
                            label="entries"
                            list={list}
                            records={logs}
                            columns={columns}
                            searchLabel="Search description or user"
                            filters={[
                                {
                                    key: 'user',
                                    label: 'User',
                                    allLabel: 'All users',
                                    options: users,
                                },
                                {
                                    key: 'module',
                                    label: 'Module',
                                    allLabel: 'All modules',
                                    options: modules,
                                },
                                {
                                    key: 'action',
                                    label: 'Action',
                                    allLabel: 'All actions',
                                    options: actions,
                                },
                            ]}
                            empty={
                                <EmptyState title="Nothing was logged in this period">
                                    Choose other dates to see earlier activity.
                                </EmptyState>
                            }
                            actions={(row) => (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Details of ${row.description}`}
                                    onClick={() => {
                                        setOpened(row);
                                        setIsOpen(true);
                                    }}
                                >
                                    Details
                                </Button>
                            )}
                        />
                    </>
                ) : (
                    <EmptyState title="Activity isn’t being logged yet">
                        Run the latest database migration to start. Activity
                        from before that can’t be added.
                    </EmptyState>
                )}
            </Page>
            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                {opened && <Details row={opened} />}
            </Dialog>
        </>
    );
}

function ExportMenu({
    isEmpty,
    period,
    filters: { search, user, module, action },
}: {
    isEmpty: boolean;
    period: ReportPeriod;
    filters: ListFilters;
}) {
    const url = (format: string) =>
        exportMethod.url({
            query: {
                from: period.start,
                to: period.end,
                format,
                ...(search && { search }),
                ...(user && { user }),
                ...(module && { module }),
                ...(action && { action }),
            },
        });

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline" disabled={isEmpty}>
                    <Download />
                    Export
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild>
                    <a href={url('xlsx')} download>
                        Excel (.xlsx)
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href={url('csv')} download>
                        CSV
                    </a>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Details({ row }: { row: Row }) {
    const facts = [
        ['User', row.user],
        ['Action', row.action],
        ['Module', row.module],
        ['IP address', row.ip_address ?? 'Not recorded'],
    ];

    return (
        <DialogContent className="max-h-[85svh] overflow-y-auto">
            <DialogHeader className="pr-6 text-left">
                <DialogTitle className="leading-snug wrap-anywhere">
                    {row.description}
                </DialogTitle>
                <DialogDescription>
                    {row.date}, {row.time}
                </DialogDescription>
            </DialogHeader>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 text-sm">
                {facts.map(([term, value]) => (
                    <div key={term} className="contents">
                        <dt className="text-muted-foreground">{term}</dt>
                        <dd className="wrap-anywhere">{value}</dd>
                    </div>
                ))}
            </dl>
            {row.changes.length > 0 && <Changes changes={row.changes} />}
            {row.url && (
                <Button
                    variant="outline"
                    className="justify-self-start"
                    asChild
                >
                    <Link href={row.url}>Open record</Link>
                </Button>
            )}
        </DialogContent>
    );
}

function Changes({ changes }: { changes: Change[] }) {
    return (
        <table className="w-full border-t text-sm">
            <thead>
                <tr className="border-b text-left text-muted-foreground">
                    <th scope="col" className="py-2 pr-4 font-medium">
                        Field
                    </th>
                    <th scope="col" className="py-2 pr-4 font-medium">
                        Before
                    </th>
                    <th scope="col" className="py-2 font-medium">
                        After
                    </th>
                </tr>
            </thead>
            <tbody className="divide-y">
                {changes.map((change) => (
                    <tr key={change.label} className="align-top">
                        <th
                            scope="row"
                            className="py-2 pr-4 text-left font-normal"
                        >
                            {change.label}
                        </th>
                        {change.old === undefined ? (
                            <td
                                colSpan={2}
                                className="py-2 text-muted-foreground"
                            >
                                Changed. The value is not logged.
                            </td>
                        ) : (
                            <>
                                <td className="py-2 pr-4 wrap-break-word">
                                    {change.old ?? 'Empty'}
                                </td>
                                <td className="py-2 wrap-break-word">
                                    {change.new ?? 'Empty'}
                                </td>
                            </>
                        )}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

AuditLogs.layout = {
    breadcrumbs: [{ title: 'Audit Logs', href: index() }],
};
