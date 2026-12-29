import { Link } from '@inertiajs/react';
import { MovedPayday } from '@/components/moved-payday';
import {
    formatDayMonth,
    formatMonth,
    formatRange,
    formatWeekday,
    relativeDay,
} from '@/lib/dates';
import { cn } from '@/lib/utils';
import { edit as editSchedule } from '@/routes/company/payroll-schedule';
import type { PayPeriod } from '@/types';
import { Card, peso, textLink } from './card';
import { MonthRuler } from './month-ruler';
import type { ApprovedPayroll, Cutoff, PayrollEstimate } from './types';

const dayOf = (date: string): number => Number(date.slice(8));

export function PayrollCard({
    today,
    payroll,
    approved,
    nextPayday,
    cutoffs,
    hasCompany,
    className,
}: {
    today: string;
    payroll: PayrollEstimate | null;
    approved: ApprovedPayroll['month'];
    nextPayday: PayPeriod | null;
    cutoffs: Cutoff[];
    hasCompany: boolean;
    className?: string;
}) {
    const month = today.slice(0, 7);
    const [year, monthNumber] = month.split('-').map(Number);
    const daysInMonth = new Date(Date.UTC(year, monthNumber, 0)).getUTCDate();
    const totals = approved ?? payroll;
    const paid = cutoffs.filter(({ payday }) => payday.startsWith(month));

    return (
        <Card
            title={`${formatMonth(today)} payroll`}
            aside={`Today, ${formatDayMonth(today)}`}
            className={className}
        >
            <MonthRuler
                daysInMonth={daysInMonth}
                today={dayOf(today)}
                paydays={paid.map(({ payday }) => dayOf(payday))}
                cutoffDays={cutoffs
                    .filter(({ end }) => end.startsWith(month))
                    .map(({ end }) => dayOf(end))}
            />

            {nextPayday ? (
                <>
                    <ul className="mt-3 flex flex-wrap justify-between gap-x-6 gap-y-3 text-[13px]">
                        {paid.map(
                            (
                                { start, end, payday, net, isApproved },
                                index,
                            ) => (
                                <li
                                    key={end}
                                    className={cn(
                                        paid.length === 2 &&
                                            index === 1 &&
                                            'text-right',
                                    )}
                                >
                                    <p className="text-muted-foreground">
                                        {formatRange(start, end)}
                                    </p>
                                    <p className="mt-0.5 text-base font-semibold tabular-nums">
                                        {net === null
                                            ? `Payday ${formatDayMonth(payday)}`
                                            : peso(net)}
                                    </p>
                                    {net !== null && (
                                        <p className="text-muted-foreground">
                                            {isApproved
                                                ? 'Approved'
                                                : 'Estimate'}
                                        </p>
                                    )}
                                </li>
                            ),
                        )}
                    </ul>
                    <p className="mt-3 text-[13px] text-pretty text-muted-foreground">
                        Next payday:{' '}
                        <Link href={editSchedule()} className={textLink}>
                            {formatWeekday(nextPayday.payday)},{' '}
                            {formatDayMonth(nextPayday.payday)}
                        </Link>
                        , {relativeDay(today, nextPayday.payday)}.{' '}
                        {nextPayday.movedFor && (
                            <>
                                <MovedPayday period={nextPayday} />.
                            </>
                        )}
                    </p>
                </>
            ) : (
                <p className="mt-3 text-[13px] text-muted-foreground">
                    {hasCompany ? (
                        <>
                            <Link href={editSchedule()} className={textLink}>
                                Set your payroll schedule
                            </Link>{' '}
                            to see cut-offs and paydays here.
                        </>
                    ) : (
                        'Cut-offs and paydays show here once your payroll schedule is set.'
                    )}
                </p>
            )}

            {totals && (
                <div className="mt-4 border-t pt-4">
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-3 @md:grid-cols-3">
                        {[
                            { label: 'Gross pay', value: totals.gross },
                            { label: 'Deductions', value: totals.deductions },
                            { label: 'Net pay', value: totals.net },
                        ].map(({ label, value }) => (
                            <div key={label}>
                                <dt className="text-[13px] text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tracking-[-0.03em] tabular-nums @2xl:text-xl">
                                    {peso(value)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="mt-3 text-[13px] text-muted-foreground">
                        {approved
                            ? `From the ${approved.runs === 1 ? 'payroll' : `${approved.runs} payrolls`} approved for this month so far.`
                            : 'Estimate from basic pay. Overtime, absences and loans are not included.'}
                    </p>
                </div>
            )}
        </Card>
    );
}
