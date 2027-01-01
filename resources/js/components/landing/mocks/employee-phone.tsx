import {
    CalendarCheckIcon,
    CalendarPlusIcon,
    ClockIcon,
    ReceiptTextIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { cutoff, featuredEmployee } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';
import { cn } from '@/lib/utils';

const actions = [
    { icon: ReceiptTextIcon, label: 'Payslips' },
    { icon: CalendarPlusIcon, label: 'File leave' },
    { icon: CalendarCheckIcon, label: 'Attendance' },
    { icon: ClockIcon, label: 'Time in' },
];

const { run } = featuredEmployee;

function PhoneFrame({ children }: { children: ReactNode }) {
    return (
        <div
            aria-hidden="true"
            className="h-full rounded-[2.75rem] border border-line bg-raised p-2.5 shadow-[0_40px_80px_-32px_rgb(0_0_0/0.6)]"
        >
            <div className="h-full rounded-[2.2rem] border border-line bg-canvas px-5 pt-4 pb-7">
                <div className="mx-auto h-1.5 w-16 rounded-full bg-ink/15" />
                {children}
            </div>
        </div>
    );
}

export function EmployeePhone() {
    return (
        <figure className="w-[19rem]">
            <PhoneFrame>
                <p className="mt-6 text-lg font-semibold">Hello, Liza</p>
                <p className="text-[13px] text-ink-soft">
                    Next payday {cutoff.payday}
                </p>
                <div className="mt-5 rounded-2xl border border-line bg-panel p-4">
                    <p className="text-[13px] text-ink-soft">Latest payslip</p>
                    <p className="mt-1 text-[1.75rem] leading-tight font-semibold tracking-[-0.035em]">
                        {formatPeso(run.net)}
                    </p>
                    <p className="mt-2 text-xs text-ink-soft">
                        {cutoff.period}
                    </p>
                </div>
                <div className="mt-3 grid grid-cols-2 gap-3">
                    {actions.map(({ icon: Icon, label }) => (
                        <div
                            key={label}
                            className="rounded-2xl border border-line p-3.5 text-[13px] font-semibold"
                        >
                            <Icon
                                className="mb-3 size-5 text-ink-soft"
                                strokeWidth={1.75}
                            />
                            {label}
                        </div>
                    ))}
                </div>
                <div className="mt-3 rounded-2xl border border-line p-3.5 text-[13px]">
                    <p className="font-semibold">Leave balance</p>
                    <p className="text-ink-soft">
                        Service Incentive Leave: 3 of 5 days left
                    </p>
                </div>
            </PhoneFrame>
            <figcaption className="sr-only">
                Employee portal with sample data: the latest payslip, shortcuts
                for payslips, leave, attendance and the time clock, and the
                leave balance.
            </figcaption>
        </figure>
    );
}

/** The payslip behind the first screen, itemised for one cut-off. */
export function PayslipPhone({ className }: { className?: string }) {
    const { name, role } = featuredEmployee;
    const lines = [
        { label: 'Basic salary', amount: run.gross, sign: '' },
        { label: 'SSS and MPF', amount: run.sss, sign: '−' },
        { label: 'PhilHealth', amount: run.philHealth, sign: '−' },
        { label: 'Pag-IBIG', amount: run.pagIbig, sign: '−' },
        { label: 'Withholding tax', amount: run.withholdingTax, sign: '−' },
    ];

    return (
        <figure className={cn('w-[19rem]', className)}>
            <PhoneFrame>
                <p className="mt-6 text-lg font-semibold">Payslip</p>
                <p className="text-[13px] text-ink-soft">{cutoff.period}</p>
                <div className="mt-5 border-t border-line pt-4 text-[13px]">
                    <p className="font-semibold">{name}</p>
                    <p className="text-ink-soft">{role}</p>
                </div>
                <div className="mt-4 text-[13px]">
                    {lines.map(({ label, amount, sign }) => (
                        <div
                            key={label}
                            className="flex justify-between border-t border-line py-3"
                        >
                            <span className="text-ink-soft">{label}</span>
                            <span className="tabular-nums">
                                {sign}
                                {formatPeso(amount)}
                            </span>
                        </div>
                    ))}
                    <div className="flex justify-between border-t border-ink/40 py-3.5 text-[15px] font-semibold">
                        <span>Net pay</span>
                        <span className="text-gold-ink tabular-nums">
                            {formatPeso(run.net)}
                        </span>
                    </div>
                </div>
                <div className="mt-3 rounded-full border border-line py-3 text-center text-[13px] font-semibold">
                    Download PDF
                </div>
            </PhoneFrame>
            <figcaption className="sr-only">
                Sample payslip for one cut-off, with each deduction listed.
            </figcaption>
        </figure>
    );
}
