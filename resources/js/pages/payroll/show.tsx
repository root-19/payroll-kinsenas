import { Head, Link, router } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { Column } from '@/components/data/data-table';
import { CheckboxField } from '@/components/data/field';
import { Page } from '@/components/data/page';
import { RecordList } from '@/components/data/record-list';
import { DecisionDialog } from '@/components/leave/decision-dialog';
import type { RunSummary } from '@/components/payroll/run';
import {
    Figures,
    formatMoment,
    peso,
    RunStatus,
} from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useListState } from '@/hooks/use-list-state';
import { formatDate, formatMonthYear, formatRange } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index as overtimePage } from '@/routes/attendance/overtime';
import { show as dailyPage } from '@/routes/attendance/daily';
import {
    approve,
    destroy,
    index,
    item as itemPage,
    pay,
    reopen,
    sendBack,
    submit,
    update,
} from '@/routes/payroll/runs';
import type { ListFilters, Paginated } from '@/types';

type Run = RunSummary & {
    unrecorded_as: 'worked' | 'absent' | null;
    unrecorded_days: number;
    negative_count: number;
    includes_leave_cash: boolean;
    employer_contributions: string;
    contribution_month: string;
    timing_label: string;
    computed_at: string | null;
    can_delete: boolean;
};

type Item = {
    id: number;
    name: string;
    employee_number: string;
    department: string | null;
    position: string | null;
    gross: string;
    deductions: string;
    net: string;
    warnings: string[] | null;
};

type Event = {
    id: number;
    event: string;
    reason: string | null;
    net: string;
    user: string;
    at: string | null;
};

type Props = {
    run: Run;
    items: Paginated<Item>;
    departments: string[];
    events: Event[];
    filters: ListFilters;
};

type Step = 'submit' | 'send-back' | 'approve' | 'pay' | 'reopen' | 'delete';

const runTitle = (run: RunSummary): string =>
    run.type === 'regular'
        ? `Payroll, ${formatRange(run.period_start, run.period_end)}`
        : `13th month pay, ${run.period_end.slice(0, 4)}`;

export default function PayrollRun({
    run,
    items,
    departments,
    events,
    filters,
}: Props) {
    const list = useListState(filters);
    const [step, setStep] = useState<Step | null>(null);
    const [updating, setUpdating] = useState(false);
    const isDraft = run.status === 'draft';
    const needsAnswer = run.unrecorded_days > 0 && run.unrecorded_as === null;

    const change = (values: Record<string, string | boolean>) =>
        router.patch(update.url(run.id), values, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setUpdating(true),
            onFinish: () => setUpdating(false),
        });

    const columns: Column<Item>[] = [
        {
            key: 'name',
            header: 'Name',
            sort: 'list_name',
            cell: ({ id, name, employee_number }) => (
                <Link
                    href={itemPage([run.id, id])}
                    className="underline-offset-4 hover:underline"
                >
                    {name}
                    <span className="block font-normal text-muted-foreground">
                        {employee_number}
                    </span>
                </Link>
            ),
        },
        {
            key: 'position',
            header: 'Position',
            hideOnPhone: true,
            cell: ({ position, department }) => (
                <span>
                    {position}
                    {department && (
                        <span className="block text-muted-foreground">
                            {department}
                        </span>
                    )}
                </span>
            ),
        },
        {
            key: 'gross',
            header: 'Gross pay',
            sort: 'gross',
            align: 'right',
            cell: ({ gross }) => peso(gross),
        },
        {
            key: 'deductions',
            header: 'Deductions',
            sort: 'deductions',
            align: 'right',
            cell: ({ deductions }) => peso(deductions),
        },
        {
            key: 'net',
            header: 'Net pay',
            sort: 'net',
            align: 'right',
            cell: ({ net }) => (
                <span
                    className={cn(
                        'font-medium',
                        Number(net) < 0 && 'text-destructive-foreground',
                    )}
                >
                    {peso(net)}
                </span>
            ),
        },
        {
            key: 'warnings',
            header: 'To check',
            className: 'xl:max-w-[52ch]',
            cell: ({ warnings }) =>
                warnings && warnings.length > 0 ? (
                    <ul className="grid gap-1 text-left text-muted-foreground">
                        {warnings.slice(0, 2).map((warning) => (
                            <li key={warning}>{warning}</li>
                        ))}
                        {warnings.length > 2 && (
                            <li>and {warnings.length - 2} more</li>
                        )}
                    </ul>
                ) : null,
        },
    ];

    return (
        <>
            <Head title={runTitle(run)} />
            <Page
                title={runTitle(run)}
                description={
                    <>
                        <RunStatus run={run} />. Payday {formatDate(run.payday)}
                        .
                        {run.type === 'regular' &&
                            ` Contributions for ${formatMonthYear(`${run.contribution_month}-01`)}: ${run.timing_label.toLowerCase()}.`}
                    </>
                }
                actions={
                    <>
                        {isDraft && (
                            <>
                                {run.can_delete && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => setStep('delete')}
                                    >
                                        Delete draft
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={updating}
                                    onClick={() => change({})}
                                >
                                    {updating ? <Spinner /> : <RefreshCw />}
                                    Update figures
                                </Button>
                                <Button
                                    type="button"
                                    disabled={
                                        updating ||
                                        needsAnswer ||
                                        run.negative_count > 0
                                    }
                                    onClick={() => setStep('submit')}
                                >
                                    Submit for approval
                                </Button>
                            </>
                        )}
                        {run.status === 'submitted' && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setStep('send-back')}
                                >
                                    Send back
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => setStep('approve')}
                                >
                                    Approve
                                </Button>
                            </>
                        )}
                        {(run.status === 'approved' ||
                            run.status === 'paid') && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setStep('reopen')}
                            >
                                Reopen
                            </Button>
                        )}
                        {run.status === 'approved' && (
                            <Button
                                type="button"
                                onClick={() => setStep('pay')}
                            >
                                Mark as paid
                            </Button>
                        )}
                    </>
                }
            >
                <Figures
                    items={[
                        { label: 'Employees', value: String(run.headcount) },
                        { label: 'Gross pay', value: peso(run.gross) },
                        { label: 'Deductions', value: peso(run.deductions) },
                        {
                            label: 'Net pay',
                            value: peso(run.net),
                            strong: true,
                        },
                        {
                            label: 'Employer contributions',
                            value: peso(run.employer_contributions),
                        },
                    ]}
                />

                {isDraft && run.unrecorded_days > 0 && (
                    <section
                        aria-label="Days without attendance"
                        className="grid gap-3 rounded-lg border border-gold-ink/60 px-4 py-4 sm:px-5"
                    >
                        <div>
                            <h2 className="font-medium">
                                {run.unrecorded_days === 1
                                    ? '1 workday has no complete attendance'
                                    : `${run.unrecorded_days} workdays have no complete attendance`}
                            </h2>
                            <p className="mt-1 max-w-[90ch] text-sm text-muted-foreground">
                                {needsAnswer
                                    ? 'They count as absent until you choose. Record them in '
                                    : `They count as ${run.unrecorded_as} in this payroll. To change single days, record them in `}
                                <Link
                                    href={dailyPage({
                                        query: { date: run.period_start },
                                    })}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    Daily Attendance
                                </Link>{' '}
                                and update the figures.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {(['worked', 'absent'] as const).map((choice) => (
                                <Button
                                    key={choice}
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-pressed={run.unrecorded_as === choice}
                                    disabled={
                                        updating || run.unrecorded_as === choice
                                    }
                                    onClick={() =>
                                        change({ unrecorded_as: choice })
                                    }
                                >
                                    {choice === 'worked'
                                        ? 'Count them as worked'
                                        : 'Count them as absent'}
                                </Button>
                            ))}
                        </div>
                    </section>
                )}

                {isDraft && run.negative_count > 0 && (
                    <p
                        role="alert"
                        className="rounded-lg border border-destructive/60 px-4 py-3 text-sm sm:px-5"
                    >
                        {run.negative_count === 1
                            ? 'One person has more deductions than pay.'
                            : `${run.negative_count} people have more deductions than pay.`}{' '}
                        Open the payslip and leave a loan or the contributions
                        for a later payroll.{' '}
                        <button
                            type="button"
                            className="underline underline-offset-4"
                            onClick={() => list.setFilter('only', 'negative')}
                        >
                            Show them
                        </button>
                    </p>
                )}

                <RecordList
                    label="employees"
                    list={list}
                    records={items}
                    columns={columns}
                    searchLabel="Search name or employee ID"
                    filters={[
                        {
                            key: 'department',
                            label: 'Department',
                            allLabel: 'All departments',
                            options: departments.map((name) => ({
                                value: name,
                                label: name,
                            })),
                        },
                        {
                            key: 'only',
                            label: 'Show',
                            allLabel: 'Everyone',
                            options: [
                                {
                                    value: 'warnings',
                                    label: `To check (${run.warning_count})`,
                                },
                                {
                                    value: 'negative',
                                    label: 'Net pay below zero',
                                },
                            ],
                        },
                    ]}
                    empty={
                        <p className="text-sm text-muted-foreground">
                            Nobody was employed in this period.
                        </p>
                    }
                />

                <div className="grid items-start gap-x-8 gap-y-6 lg:grid-cols-2">
                    {isDraft && run.type === 'regular' && (
                        <div className="grid gap-4">
                            <CheckboxField
                                id="includes_leave_cash"
                                label="Pay unused leave from closed years"
                                hint="Only the days that you chose to pay in cash when you closed the leave year."
                                checked={run.includes_leave_cash}
                                disabled={updating}
                                onCheckedChange={(checked) =>
                                    change({ includes_leave_cash: checked })
                                }
                            />
                            <p className="text-sm text-muted-foreground">
                                Only approved overtime is paid.{' '}
                                <Link
                                    href={overtimePage()}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    Check pending overtime
                                </Link>
                            </p>
                        </div>
                    )}
                    <section aria-label="History">
                        <h2 className="font-medium">History</h2>
                        <ul className="mt-2 divide-y border-y text-sm">
                            {events.map((event) => (
                                <li key={event.id} className="py-2">
                                    <span className="capitalize">
                                        {event.event}
                                    </span>{' '}
                                    by {event.user}
                                    {event.at && `, ${formatMoment(event.at)}`}.
                                    Net pay {peso(event.net)}.
                                    {event.reason && (
                                        <span className="block wrap-anywhere text-muted-foreground">
                                            {event.reason}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {isDraft && run.computed_at && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                Figures updated {formatMoment(run.computed_at)}.
                            </p>
                        )}
                    </section>
                </div>
            </Page>

            <DecisionDialog
                open={step === 'submit'}
                onOpenChange={() => setStep(null)}
                title="Submit this payroll?"
                url={submit.url(run.id)}
                submitLabel="Submit"
            >
                Net pay is {peso(run.net)} for {run.headcount}{' '}
                {run.headcount === 1 ? 'person' : 'people'}. You can still send
                it back before it is approved.
            </DecisionDialog>
            <DecisionDialog
                open={step === 'approve'}
                onOpenChange={() => setStep(null)}
                title="Approve this payroll?"
                url={approve.url(run.id)}
                submitLabel="Approve"
            >
                This locks the figures, takes the deductions off the loan
                balances and releases the payslips. Later changes to rates or
                attendance will not touch it.
            </DecisionDialog>
            <DecisionDialog
                open={step === 'pay'}
                onOpenChange={() => setStep(null)}
                title="Mark as paid?"
                url={pay.url(run.id)}
                submitLabel="Mark as paid"
            >
                This only records it. Send the money through your bank as usual.
            </DecisionDialog>
            <DecisionDialog
                open={step === 'send-back'}
                onOpenChange={() => setStep(null)}
                title="Send back to draft?"
                url={sendBack.url(run.id)}
                submitLabel="Send back"
                note={{ label: 'Reason' }}
            >
                The figures can be changed again.
            </DecisionDialog>
            <DecisionDialog
                open={step === 'reopen'}
                onOpenChange={() => setStep(null)}
                title="Reopen this payroll?"
                url={reopen.url(run.id)}
                submitLabel="Reopen"
                note={{ label: 'Reason' }}
            >
                The loan deductions go back on the loans, and employees cannot
                see these payslips until you approve the payroll again.
            </DecisionDialog>
            <ConfirmDelete
                open={step === 'delete'}
                onOpenChange={() => setStep(null)}
                name="this draft"
                url={destroy.url(run.id)}
            >
                Its figures and manual adjustments are lost. Attendance, leave
                and loans stay as they are.
            </ConfirmDelete>
        </>
    );
}

PayrollRun.layout = {
    breadcrumbs: [{ title: 'Payroll', href: index() }],
};
