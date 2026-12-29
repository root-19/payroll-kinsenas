import { Link } from '@inertiajs/react';
import { formatMonth, formatRange } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { item } from '@/routes/payroll/runs';
import { peso, textLink } from './card';
import type { ApprovedPayslip, EmployeePay } from './types';

/** The latest approved payslip, or an estimate for the month without one. */
export function PayslipCard({
    today,
    employee,
    payslip,
    className,
}: {
    today: string;
    employee?: EmployeePay;
    payslip?: ApprovedPayslip;
    className?: string;
}) {
    const pay = payslip ?? employee?.pay;
    const lines = [
        { label: 'SSS', value: pay?.sss },
        { label: 'PhilHealth', value: pay?.philHealth },
        { label: 'Pag-IBIG', value: pay?.pagIbig },
        { label: 'Withholding tax', value: pay?.withholdingTax },
        ...(payslip && Number(payslip.other) > 0
            ? [{ label: 'Other deductions', value: payslip.other }]
            : []),
    ];

    return (
        <section
            aria-label={payslip ? 'Payslip' : 'Estimated payslip'}
            aria-live="polite"
            className={cn(
                'min-w-0 flex-1 rounded-2xl border bg-card p-4 shadow-[0_24px_60px_-20px_rgb(0_0_0/0.25)] sm:p-5 dark:bg-[#1f1f1f] dark:shadow-[0_24px_60px_-20px_rgb(0_0_0/0.55)]',
                className,
            )}
        >
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="min-w-0 truncate text-[15px] font-semibold">
                    {employee?.name ?? 'Payslip'}
                </h2>
                <span className="shrink-0 text-[13px] text-muted-foreground">
                    {payslip ? (
                        <Link
                            href={item([payslip.runId, payslip.id])}
                            className={textLink}
                        >
                            Open payslip
                        </Link>
                    ) : employee ? (
                        'Estimated payslip'
                    ) : (
                        'No employee yet'
                    )}
                </span>
            </div>
            <p className="mt-3 text-[13px] text-muted-foreground">
                Net pay,{' '}
                {payslip
                    ? formatRange(payslip.start, payslip.end)
                    : formatMonth(today)}
            </p>
            <p className="text-[1.75rem] leading-tight font-semibold tracking-[-0.035em] tabular-nums">
                {peso(pay?.net ?? '0')}
            </p>
            <dl className="mt-3 space-y-1.5 border-t pt-3 text-sm">
                <div className="flex justify-between">
                    <dt className="text-muted-foreground">Gross pay</dt>
                    <dd className="tabular-nums">{peso(pay?.gross ?? '0')}</dd>
                </div>
                {lines.map(({ label, value = '0' }) => (
                    <div key={label} className="flex justify-between">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="tabular-nums">
                            {Number(value) > 0 && '−'}
                            {peso(value)}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
