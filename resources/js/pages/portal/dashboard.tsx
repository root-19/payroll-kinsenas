import { Head, Link } from '@inertiajs/react';
import { leaveDays } from '@/components/attendance/amounts';
import { Card, peso, textLink } from '@/components/dashboard/card';
import { Page } from '@/components/data/page';
import type { NamedBalance } from '@/components/portal/leave-balances';
import { LeaveBalances } from '@/components/portal/leave-balances';
import type { TimeClockState } from '@/components/portal/time-clock';
import { TimeClock } from '@/components/portal/time-clock';
import { Button } from '@/components/ui/button';
import {
    formatDate,
    formatMinutes,
    formatRange,
    formatShortDate,
    formatWeekday,
    relativeDay,
} from '@/lib/dates';
import type { PayslipSummary } from '@/lib/payslips';
import { payslipPeriod } from '@/lib/payslips';
import { attendance as attendancePage } from '@/routes/portal';
import { create, index as leavePage } from '@/routes/portal/leave';
import {
    download,
    index as payslipsPage,
    show as payslipPage,
} from '@/routes/portal/payslips';
import type { AttendanceTotals } from '@/types';

type Props = {
    firstName: string;
    today: string;
    /** Null when the company does not use the time clock. */
    timeClock: TimeClockState | null;
    nextPayday: {
        start: string;
        end: string;
        payday: string;
        movedFor: string | null;
    } | null;
    payslip: PayslipSummary | null;
    balances: NamedBalance[];
    attendance: {
        period: { start: string; end: string };
        totals: AttendanceTotals | null;
    };
    holidays: { id: number; name: string; date: string; type_label: string }[];
};

const empty = 'mt-3 text-sm text-muted-foreground';

export default function PortalDashboard({
    firstName,
    today,
    timeClock,
    nextPayday,
    payslip,
    balances,
    attendance,
    holidays,
}: Props) {
    const { period, totals } = attendance;

    return (
        <>
            <Head title="Home" />
            <Page
                title={`Hello, ${firstName}`}
                description={`${formatWeekday(today)}, ${formatDate(today)}`}
                actions={
                    <Button asChild>
                        <Link href={create()}>File leave</Link>
                    </Button>
                }
            >
                {timeClock && <TimeClock clock={timeClock} today={today} />}
                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-12">
                    <Card title="Next payday" className="xl:col-span-3">
                        {nextPayday ? (
                            <>
                                <p className="mt-3 text-3xl font-semibold tracking-tight tabular-nums">
                                    {formatShortDate(nextPayday.payday)}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {formatWeekday(nextPayday.payday)},{' '}
                                    {relativeDay(today, nextPayday.payday)}. For{' '}
                                    {formatRange(
                                        nextPayday.start,
                                        nextPayday.end,
                                    )}
                                    .
                                </p>
                                {nextPayday.movedFor && (
                                    <p className="mt-2 text-sm text-gold-ink">
                                        Paid earlier because of{' '}
                                        {nextPayday.movedFor}.
                                    </p>
                                )}
                            </>
                        ) : (
                            <p className={empty}>
                                Your company has not set its paydays yet.
                            </p>
                        )}
                    </Card>
                    <Card
                        title="Latest payslip"
                        aside={
                            payslip && (
                                <Link
                                    href={payslipsPage()}
                                    className={textLink}
                                >
                                    All payslips
                                </Link>
                            )
                        }
                        className="xl:col-span-3"
                    >
                        {payslip ? (
                            <>
                                <p className="mt-3 text-3xl font-semibold tracking-tight tabular-nums">
                                    {peso(payslip.net)}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Net pay, {payslipPeriod(payslip)}
                                </p>
                                <p className="mt-2 flex gap-4 text-[13px]">
                                    <Link
                                        href={payslipPage(payslip.id)}
                                        className={textLink}
                                    >
                                        View
                                    </Link>
                                    <a
                                        href={download.url(payslip.id)}
                                        className={textLink}
                                    >
                                        Download PDF
                                    </a>
                                </p>
                            </>
                        ) : (
                            <p className={empty}>
                                No payslip yet. It appears once your company
                                approves the payroll.
                            </p>
                        )}
                    </Card>
                    <Card
                        title="Attendance this cut-off"
                        aside={formatRange(period.start, period.end)}
                        className="lg:col-span-2 xl:col-span-6"
                    >
                        {totals ? (
                            <dl className="mt-4 grid grid-cols-3 gap-x-6 gap-y-4 text-sm sm:grid-cols-6">
                                {[
                                    ['Present', totals.days_present],
                                    ['Absent', totals.days_absent],
                                    ['On leave', leaveDays(totals)],
                                    ['Late', formatMinutes(totals.late)],
                                    ['Worked', formatMinutes(totals.worked)],
                                    [
                                        'Overtime',
                                        formatMinutes(totals.overtime),
                                    ],
                                ].map(([label, value]) => (
                                    <div key={label}>
                                        <dt className="text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="mt-0.5 text-base font-semibold tabular-nums">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        ) : (
                            <p className={empty}>
                                Nothing is recorded for this cut-off yet.
                            </p>
                        )}
                        <p className="mt-4 text-[13px]">
                            <Link href={attendancePage()} className={textLink}>
                                See each day
                            </Link>
                        </p>
                    </Card>
                    <Card
                        title="Leave balance"
                        aside={
                            <Link href={leavePage()} className={textLink}>
                                My requests
                            </Link>
                        }
                        className="xl:col-span-7"
                    >
                        {balances.length > 0 ? (
                            <div className="mt-1 -mb-3">
                                <LeaveBalances balances={balances} />
                            </div>
                        ) : (
                            <p className={empty}>
                                Your company has not set up leave yet.
                            </p>
                        )}
                    </Card>
                    <Card title="Upcoming holidays" className="xl:col-span-5">
                        {holidays.length > 0 ? (
                            <ul className="mt-1 -mb-3 divide-y text-sm">
                                {holidays.map((holiday) => (
                                    <li
                                        key={holiday.id}
                                        className="flex justify-between gap-4 py-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium wrap-anywhere">
                                                {holiday.name}
                                            </p>
                                            <p className="text-[13px] text-muted-foreground">
                                                {holiday.type_label}
                                            </p>
                                        </div>
                                        <div className="shrink-0 text-right tabular-nums">
                                            <p>
                                                {formatShortDate(holiday.date)}
                                            </p>
                                            <p className="text-[13px] text-muted-foreground">
                                                {relativeDay(
                                                    today,
                                                    holiday.date,
                                                )}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className={empty}>No holidays listed.</p>
                        )}
                    </Card>
                </div>
            </Page>
        </>
    );
}
