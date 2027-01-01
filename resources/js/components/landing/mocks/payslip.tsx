import { DownloadIcon } from 'lucide-react';
import { cutoff, featuredEmployee } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';
import { roundCentavo } from '@/lib/ph-payroll';
import { cn } from '@/lib/utils';

type Line = { label: string; detail?: string; amount: number };

const { name, number, role, department, salary, run } = featuredEmployee;

const loan = { payment: 1_000, balance: 11_000 };

const earnings: Line[] = [{ label: 'Basic salary', amount: run.gross }];
const deductions: Line[] = [
    {
        label: 'SSS loan',
        detail: `Balance after this: ${formatPeso(loan.balance)}`,
        amount: loan.payment,
    },
];
const contributions: Line[] = [
    { label: 'SSS and MPF', amount: run.sss },
    { label: 'PhilHealth', amount: run.philHealth },
    { label: 'Pag-IBIG', amount: run.pagIbig },
    { label: 'Withholding tax', amount: run.withholdingTax },
];

function Lines({
    title,
    lines,
    total,
    className,
}: {
    title: string;
    lines: Line[];
    total: string;
    className?: string;
}) {
    return (
        <section aria-label={title} className={cn('p-5 sm:px-7', className)}>
            <h4 className="font-semibold">{title}</h4>
            <dl className="mt-2">
                {lines.map(({ label, detail, amount }) => (
                    <div
                        key={label}
                        className="flex justify-between gap-4 border-b border-line py-2"
                    >
                        <dt>
                            {label}
                            {detail && (
                                <span className="block text-[13px] text-ink-soft">
                                    {detail}
                                </span>
                            )}
                        </dt>
                        <dd className="shrink-0 tabular-nums">
                            {formatPeso(amount)}
                        </dd>
                    </div>
                ))}
                <div className="flex justify-between gap-4 pt-2.5 font-semibold">
                    <dt>{total}</dt>
                    <dd className="shrink-0 tabular-nums">
                        {formatPeso(
                            roundCentavo(
                                lines.reduce(
                                    (sum, { amount }) => sum + amount,
                                    0,
                                ),
                            ),
                        )}
                    </dd>
                </div>
            </dl>
        </section>
    );
}

/**
 * The payslip of the app (resources/js/components/payroll/payslip.tsx) with
 * sample data: the same sections in the same order.
 */
export function Payslip({ className }: { className?: string }) {
    return (
        <figure
            className={cn(
                '@container rounded-3xl border border-line bg-panel text-[15px] shadow-soft',
                className,
            )}
        >
            <figcaption className="sr-only">
                Sample payslip for one cut-off
            </figcaption>
            <div className="flex flex-wrap justify-between gap-x-8 gap-y-3 border-b border-line p-5 sm:px-7">
                <div>
                    <p className="font-semibold">Sampaguita Trading</p>
                    <p className="text-sm text-ink-soft">
                        Sample company, Quezon City
                    </p>
                </div>
                <div className="@md:text-right">
                    <p className="font-semibold">Payslip</p>
                    <p className="text-sm text-ink-soft">
                        {cutoff.period}. Payday {cutoff.payday}
                    </p>
                </div>
            </div>
            <div className="flex flex-wrap justify-between gap-x-8 gap-y-2 border-b border-line p-5 text-sm sm:px-7">
                <p>
                    <span className="block text-[15px] font-semibold">
                        {name}
                    </span>
                    <span className="text-ink-soft">
                        {number}. {role}, {department}
                    </span>
                </p>
                <p className="@md:text-right">
                    <span className="block text-ink-soft">Monthly rate</span>
                    <span className="tabular-nums">{formatPeso(salary)}</span>
                </p>
            </div>
            <div className="grid @2xl:grid-cols-2">
                <Lines
                    title="Earnings"
                    lines={earnings}
                    total="Gross pay"
                    className="border-b border-line @2xl:border-r @2xl:border-b-0"
                />
                <div>
                    <Lines
                        title="Deductions"
                        lines={deductions}
                        total="Total deductions"
                        className="border-b border-line"
                    />
                    <Lines
                        title="Contributions and tax"
                        lines={contributions}
                        total="Total contributions and tax"
                    />
                </div>
            </div>
            <div className="flex items-baseline justify-between gap-4 border-y-2 border-gold-ink/50 p-5 sm:px-7">
                <p className="text-base font-semibold">Net pay</p>
                <p className="text-2xl font-semibold tracking-[-0.03em] tabular-nums sm:text-3xl">
                    {formatPeso(roundCentavo(run.net - loan.payment))}
                </p>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 p-5 text-sm text-ink-soft sm:px-7">
                <p className="max-w-[52ch]">
                    Paid by the employer for this period:{' '}
                    {formatPeso(run.employer)} in SSS, PhilHealth and Pag-IBIG.
                </p>
                <span
                    aria-hidden="true"
                    className="inline-flex h-9 items-center gap-2 rounded-full border border-line px-4 text-[13px] font-semibold text-ink"
                >
                    <DownloadIcon className="size-3.5" />
                    Download PDF
                </span>
            </div>
        </figure>
    );
}
