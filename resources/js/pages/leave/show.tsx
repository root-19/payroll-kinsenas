import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Page } from '@/components/data/page';
import { BalanceEffects } from '@/components/leave/balance-effects';
import { DecisionDialog } from '@/components/leave/decision-dialog';
import { LeaveStatusText } from '@/components/leave/leave-status';
import { Note } from '@/components/leave/note';
import { Button } from '@/components/ui/button';
import { formatDate, formatShortDate } from '@/lib/dates';
import type { BalanceEffect } from '@/lib/leave';
import { formatLeaveDates, formatLeaveDays } from '@/lib/leave';
import { show as dailyAttendance } from '@/routes/attendance/daily';
import { show as employeeBalance } from '@/routes/leave/balances';
import {
    approve,
    attachment,
    cancel,
    decline,
    index,
} from '@/routes/leave/requests';

type Props = {
    request: {
        id: number;
        employee_id: number;
        employee: string;
        employee_number: string | null;
        employee_deleted: boolean;
        department: string | null;
        type: string;
        type_note: string | null;
        start_date: string;
        end_date: string;
        half_day: string | null;
        days: number;
        dates: string[];
        is_paid: boolean;
        status: string;
        status_label: string;
        over_limit: boolean;
        reason: string | null;
        attachment_name: string | null;
        filed_by: string | null;
        filed_by_employee: boolean;
        filed_on: string | null;
        decided_by: string | null;
        decided_on: string | null;
        decision_note: string | null;
    };
    /** Only for pending requests. */
    check: {
        errors: string[];
        over_limit: string[];
        balances: BalanceEffect[];
    } | null;
    recountedDays: number | null;
    attendanceConflicts: string[];
};

type Decision = 'approve' | 'decline' | 'cancel';

export default function LeaveRequest({
    request,
    check,
    recountedDays,
    attendanceConflicts,
}: Props) {
    const [dialog, setDialog] = useState<Decision | null>(null);
    const isPending = request.status === 'pending';
    const title = `${request.type}: ${request.employee}`;
    const what = `${request.employee}, ${formatLeaveDates(request)} (${formatLeaveDays(request.days)}).`;
    const isOver = (check?.over_limit.length ?? 0) > 0;
    const dialogProps = (name: Decision) => ({
        open: dialog === name,
        onOpenChange: (open: boolean) => setDialog(open ? name : null),
    });

    return (
        <>
            <Head title={title} />
            <Page
                title={title}
                actions={
                    <>
                        {(isPending || request.status === 'approved') && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setDialog('cancel')}
                            >
                                Cancel request
                            </Button>
                        )}
                        {isPending && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDialog('decline')}
                                >
                                    Decline
                                </Button>
                                <Button
                                    type="button"
                                    disabled={(check?.errors.length ?? 0) > 0}
                                    onClick={() => setDialog('approve')}
                                >
                                    Approve
                                </Button>
                            </>
                        )}
                    </>
                }
            >
                {check?.errors.map((error) => (
                    <Note key={error}>
                        {error} This request can no longer be approved.
                    </Note>
                ))}
                {isOver && <Note>{check?.over_limit.join(' ')}</Note>}
                {recountedDays !== null && (
                    <Note>
                        The shift or holidays changed after this was filed. The
                        same dates now count as {formatLeaveDays(recountedDays)}
                        . To use the new count, cancel this request and file it
                        again.
                    </Note>
                )}
                {attendanceConflicts.length > 0 && (
                    <Note>
                        <p>
                            {request.status === 'approved'
                                ? 'Attendance already saved for these days does not show this leave:'
                                : 'Attendance saved for these days still shows leave:'}
                        </p>
                        <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                            {attendanceConflicts.map((date) => (
                                <Link
                                    key={date}
                                    href={dailyAttendance({ query: { date } })}
                                    className="underline underline-offset-4"
                                >
                                    {formatShortDate(date)}
                                </Link>
                            ))}
                        </p>
                    </Note>
                )}

                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_26rem]">
                    <dl className="grid gap-x-8 gap-y-5 rounded-lg border bg-card p-5 text-sm sm:grid-cols-2">
                        <Detail label="Employee">
                            {request.employee_deleted ? (
                                `${request.employee} (deleted)`
                            ) : (
                                <Link
                                    href={employeeBalance(request.employee_id, {
                                        query: {
                                            year: request.start_date.slice(
                                                0,
                                                4,
                                            ),
                                        },
                                    })}
                                    className="underline underline-offset-4"
                                >
                                    {request.employee}
                                </Link>
                            )}
                            <span className="block text-muted-foreground">
                                {[request.employee_number, request.department]
                                    .filter(Boolean)
                                    .join(', ')}
                            </span>
                        </Detail>
                        <Detail label="Leave type">
                            {request.type},{' '}
                            {request.is_paid ? 'paid' : 'unpaid'}
                        </Detail>
                        <Detail label="Dates">
                            {formatLeaveDates(request)}
                        </Detail>
                        <Detail label="Days used">
                            {formatLeaveDays(request.days)}
                        </Detail>
                        <Detail label="Reason" wide>
                            {request.reason ? (
                                <span className="whitespace-pre-wrap">
                                    {request.reason}
                                </span>
                            ) : (
                                <Empty>None given</Empty>
                            )}
                        </Detail>
                        <Detail label="Attachment" wide>
                            {request.attachment_name ? (
                                <a
                                    href={attachment.url(request.id)}
                                    className="inline-flex items-center gap-1.5 underline underline-offset-4"
                                >
                                    <Download
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {request.attachment_name}
                                </a>
                            ) : (
                                <Empty>None</Empty>
                            )}
                        </Detail>
                    </dl>

                    <div className="grid gap-5 rounded-lg border bg-card p-5">
                        <dl className="grid gap-4 text-sm">
                            <Detail label="Status">
                                <LeaveStatusText
                                    status={request.status}
                                    label={request.status_label}
                                />
                                {request.over_limit &&
                                    ', past the balance or limit'}
                            </Detail>
                            <Detail label="Filed">
                                {by(
                                    request.filed_by_employee
                                        ? 'the employee'
                                        : request.filed_by,
                                    request.filed_on,
                                )}
                            </Detail>
                            {request.decided_on && (
                                <Detail label={request.status_label}>
                                    {by(request.decided_by, request.decided_on)}
                                </Detail>
                            )}
                            {request.decision_note && (
                                <Detail label="Note">
                                    <span className="whitespace-pre-wrap">
                                        {request.decision_note}
                                    </span>
                                </Detail>
                            )}
                        </dl>
                        {check && check.balances.length > 0 && (
                            <BalanceEffects balances={check.balances} />
                        )}
                        {isPending && request.type_note && (
                            <p className="text-sm text-muted-foreground">
                                About this leave: {request.type_note}
                            </p>
                        )}
                    </div>
                </div>
            </Page>

            <DecisionDialog
                {...dialogProps('approve')}
                title={isOver ? 'Approve past the limit?' : 'Approve leave?'}
                url={approve.url(request.id)}
                submitLabel={isOver ? 'Approve anyway' : 'Approve'}
                pastLimit={isOver}
            >
                {what} {check?.over_limit.join(' ')}
            </DecisionDialog>
            <DecisionDialog
                {...dialogProps('decline')}
                title="Decline leave?"
                url={decline.url(request.id)}
                submitLabel="Decline"
                note={{ label: 'Reason' }}
            >
                {what}
            </DecisionDialog>
            <DecisionDialog
                {...dialogProps('cancel')}
                title="Cancel this request?"
                url={cancel.url(request.id)}
                submitLabel="Cancel request"
                note={{ label: 'Reason', optional: true }}
            >
                {what}{' '}
                {request.status === 'approved' &&
                    'The days go back to the balance.'}
            </DecisionDialog>
        </>
    );
}

const by = (name: string | null, date: string | null): string =>
    [date && formatDate(date), name && `by ${name}`].filter(Boolean).join(', ');

function Empty({ children }: { children: ReactNode }) {
    return <span className="text-muted-foreground">{children}</span>;
}

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 wrap-anywhere tabular-nums">{children}</dd>
        </div>
    );
}

LeaveRequest.layout = {
    breadcrumbs: [{ title: 'Leave Requests', href: index() }],
};
