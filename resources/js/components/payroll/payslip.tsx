import { Fragment } from 'react';
import { formatDate, formatRange } from '@/lib/dates';
import { formatPeso } from '@/lib/format';
import { cn } from '@/lib/utils';

export type PayslipLine = {
    id: number;
    code: string;
    label: string;
    detail: string | null;
    amount: string;
};

/** What Payslips::present() returns. Amounts are decimal strings. */
export type PayslipData = {
    id: number;
    title: string;
    is_thirteenth_month: boolean;
    status: string;
    status_label: string;
    company: { name: string; trade_name: string | null; address: string };
    period: { start: string; end: string };
    payday: string;
    employee: {
        name: string;
        number: string;
        department: string | null;
        position: string | null;
        salary_type: 'monthly' | 'daily' | 'hourly';
        rate: string;
        numbers: Partial<Record<string, string | null>>;
    };
    earnings: PayslipLine[];
    deductions: PayslipLine[];
    contributions: PayslipLine[];
    employer: { sss: string; mpf: string; philhealth: string; pagibig: string };
    totals: {
        gross: string;
        deductions: string;
        contributions: string;
        taxable: string;
        net: string;
    };
    year: string;
    /** Null until the payroll is approved. */
    year_to_date: Record<string, string> | null;
};

const peso = (amount: string | undefined): string =>
    formatPeso(Number(amount ?? 0)).replace('₱-', '-₱');

const rateLabels = { monthly: 'Monthly', daily: 'Daily', hourly: 'Hourly' };

const numberLabels = [
    ['tin', 'TIN'],
    ['sss_number', 'SSS'],
    ['philhealth_number', 'PhilHealth'],
    ['pagibig_number', 'Pag-IBIG'],
] as const;

/** Only the payslip goes on paper, in black on white. */
const printStyles = `
@media print {
    @page { size: A4; margin: 14mm; }
    body * { visibility: hidden; }
    [data-payslip], [data-payslip] * { visibility: visible; color: #000 !important; }
    [data-payslip] { position: absolute; inset: 0 auto auto 0; width: 100%; border: 0 !important; background: #fff !important; }
}`;

export function Payslip({
    payslip,
    className,
}: {
    payslip: PayslipData;
    className?: string;
}) {
    const { company, employee, totals, employer } = payslip;
    const year = payslip.year_to_date;
    const numbers = numberLabels.filter(([key]) => employee.numbers[key]);

    return (
        <article
            data-payslip
            aria-label={`${payslip.title} of ${employee.name}`}
            className={cn(
                'min-w-0 rounded-lg border bg-card text-sm',
                className,
            )}
        >
            <style>{printStyles}</style>
            <header className="flex flex-wrap justify-between gap-x-8 gap-y-3 border-b px-4 py-4 sm:px-6">
                <div className="min-w-0">
                    <p className="text-base font-semibold wrap-anywhere">
                        {company.trade_name || company.name}
                    </p>
                    <p className="text-muted-foreground">{company.address}</p>
                </div>
                <div className="sm:text-right">
                    <p className="text-base font-semibold">{payslip.title}</p>
                    <p className="text-muted-foreground">
                        {formatRange(payslip.period.start, payslip.period.end)}
                    </p>
                    <p className="text-muted-foreground">
                        Payday {formatDate(payslip.payday)}
                    </p>
                </div>
            </header>

            <div className="grid gap-x-8 gap-y-3 border-b px-4 py-4 sm:grid-cols-2 sm:px-6">
                <div className="min-w-0">
                    <p className="font-medium wrap-anywhere">{employee.name}</p>
                    <p className="text-muted-foreground">{employee.number}</p>
                    <p className="text-muted-foreground">
                        {[employee.position, employee.department]
                            .filter(Boolean)
                            .join(', ')}
                    </p>
                </div>
                <dl className="grid grid-cols-[auto_1fr] content-start gap-x-4 gap-y-0.5">
                    <dt className="text-muted-foreground">
                        {rateLabels[employee.salary_type]} rate
                    </dt>
                    <dd className="tabular-nums">{peso(employee.rate)}</dd>
                    {numbers.map(([key, label]) => (
                        <Fragment key={key}>
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="tabular-nums">
                                {employee.numbers[key]}
                            </dd>
                        </Fragment>
                    ))}
                </dl>
            </div>

            <div className="grid lg:grid-cols-2">
                <Lines
                    title="Earnings"
                    lines={payslip.earnings}
                    total={{ label: 'Gross pay', amount: totals.gross }}
                    className="lg:border-r"
                />
                <div className="max-lg:border-t">
                    {payslip.deductions.length > 0 && (
                        <Lines
                            title="Deductions"
                            lines={payslip.deductions}
                            total={{
                                label: 'Total deductions',
                                amount: totals.deductions,
                            }}
                            className="border-b"
                        />
                    )}
                    <Lines
                        title="Contributions and tax"
                        lines={payslip.contributions}
                        total={{
                            label: 'Total contributions and tax',
                            amount: totals.contributions,
                        }}
                    />
                </div>
            </div>

            <div className="flex items-baseline justify-between gap-4 border-y-2 border-gold-ink/50 px-4 py-4 sm:px-6">
                <p className="text-base font-semibold">Net pay</p>
                <p
                    className={cn(
                        'text-2xl font-semibold tracking-[-0.03em] tabular-nums',
                        Number(totals.net) < 0 && 'text-destructive-foreground',
                    )}
                >
                    {peso(totals.net)}
                </p>
            </div>

            {year && (
                <section
                    aria-label={`Year to date, ${payslip.year}`}
                    className="px-4 py-4 sm:px-6"
                >
                    <h3 className="font-medium">
                        Year to date, {payslip.year}
                    </h3>
                    <dl className="mt-2 grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-4 xl:grid-cols-7">
                        {[
                            ['Gross pay', year.gross],
                            ['Taxable pay', year.taxable],
                            ['Withholding tax', year.withholding_tax],
                            [
                                'SSS and MPF',
                                String(
                                    Number(year.sss_employee) +
                                        Number(year.mpf_employee),
                                ),
                            ],
                            ['PhilHealth', year.philhealth_employee],
                            ['Pag-IBIG', year.pagibig_employee],
                            ['Net pay', year.net],
                        ].map(([label, amount]) => (
                            <div key={label}>
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="tabular-nums">{peso(amount)}</dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}

            {!payslip.is_thirteenth_month && (
                <p className="border-t px-4 py-3 text-muted-foreground sm:px-6">
                    Paid by the employer for this period: SSS with EC{' '}
                    {peso(employer.sss)}, MPF {peso(employer.mpf)}, PhilHealth{' '}
                    {peso(employer.philhealth)}, Pag-IBIG{' '}
                    {peso(employer.pagibig)}.
                </p>
            )}
        </article>
    );
}

function Lines({
    title,
    lines,
    total,
    className,
}: {
    title: string;
    lines: PayslipLine[];
    total: { label: string; amount: string };
    className?: string;
}) {
    return (
        <section
            aria-label={title}
            className={cn('min-w-0 px-4 py-4 sm:px-6', className)}
        >
            <h3 className="font-medium">{title}</h3>
            <dl className="mt-2">
                {lines.length === 0 && (
                    <p className="py-1.5 text-muted-foreground">None</p>
                )}
                {lines.map(({ id, label, detail, amount }) => (
                    <div
                        key={id}
                        className="flex justify-between gap-4 border-b border-border/60 py-1.5"
                    >
                        <dt className="min-w-0 wrap-anywhere">
                            {label}
                            {detail && (
                                <span className="block text-[13px] text-muted-foreground">
                                    {detail}
                                </span>
                            )}
                        </dt>
                        <dd className="shrink-0 tabular-nums">
                            {peso(amount)}
                        </dd>
                    </div>
                ))}
                <div className="flex justify-between gap-4 pt-2 font-medium">
                    <dt>{total.label}</dt>
                    <dd className="shrink-0 tabular-nums">
                        {peso(total.amount)}
                    </dd>
                </div>
            </dl>
        </section>
    );
}
