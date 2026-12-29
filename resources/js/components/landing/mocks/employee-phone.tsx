import {
    BellIcon,
    CalendarPlusIcon,
    ClockIcon,
    FileDownIcon,
    ReceiptTextIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { featuredEmployee } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';
import { splitCutoffs } from '@/lib/ph-payroll';
import { cn } from '@/lib/utils';

const actions = [
    { icon: ReceiptTextIcon, label: 'Payslip' },
    { icon: CalendarPlusIcon, label: 'File leave' },
    { icon: ClockIcon, label: 'Attendance' },
    { icon: FileDownIcon, label: 'BIR 2316' },
];

const [firstCutoff, secondCutoff] = splitCutoffs(featuredEmployee.pay.net);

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
                <div className="mt-6 flex items-center justify-between">
                    <div>
                        <p className="text-[13px] text-ink-soft">
                            Good morning
                        </p>
                        <p className="font-semibold">Liza</p>
                    </div>
                    <span className="relative grid size-9 place-items-center rounded-full border border-line">
                        <BellIcon className="size-4" />
                        <span className="absolute top-0 right-0 size-2.5 rounded-full bg-mark ring-2 ring-canvas" />
                    </span>
                </div>
                <div className="mt-6 rounded-2xl border border-line bg-panel p-4">
                    <p className="text-[13px] text-ink-soft">
                        Net pay, 30 December
                    </p>
                    <p className="mt-1 text-[1.75rem] leading-tight font-semibold tracking-[-0.035em]">
                        {formatPeso(secondCutoff)}
                    </p>
                    <p className="mt-2 text-xs text-ink-soft">
                        15 December: {formatPeso(firstCutoff)}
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
                    <p className="font-semibold">Leave approved</p>
                    <p className="text-ink-soft">Vacation, 4 to 5 January</p>
                </div>
            </PhoneFrame>
            <figcaption className="sr-only">
                Employee app with sample data: latest net pay, shortcuts for
                payslip, leave, attendance and BIR 2316, and a leave approval
                notice.
            </figcaption>
        </figure>
    );
}

/** The payslip behind the first screen, itemised for one cut-off. */
export function PayslipPhone({ className }: { className?: string }) {
    const { pay, name, role } = featuredEmployee;
    const lines = [
        { label: 'Basic pay', amount: pay.gross, sign: '' },
        { label: 'SSS', amount: pay.sss, sign: '−' },
        { label: 'PhilHealth', amount: pay.philHealth, sign: '−' },
        { label: 'Pag-IBIG', amount: pay.pagIbig, sign: '−' },
        { label: 'Withholding tax', amount: pay.withholdingTax, sign: '−' },
    ];

    return (
        <figure className={cn('w-[19rem]', className)}>
            <PhoneFrame>
                <p className="mt-6 text-lg font-semibold">Payslip</p>
                <p className="text-[13px] text-ink-soft">16 to 31 December</p>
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
                                {formatPeso(splitCutoffs(amount)[1])}
                            </span>
                        </div>
                    ))}
                    <div className="flex justify-between border-t border-ink/40 py-3.5 text-[15px] font-semibold">
                        <span>Net pay</span>
                        <span className="text-gold-ink tabular-nums">
                            {formatPeso(secondCutoff)}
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
