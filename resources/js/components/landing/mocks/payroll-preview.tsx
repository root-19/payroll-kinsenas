import { LockKeyholeIcon, LockKeyholeOpenIcon } from 'lucide-react';
import { useState } from 'react';
import { employees } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';
import type { PayrollBreakdown } from '@/lib/ph-payroll';
import { roundCentavo } from '@/lib/ph-payroll';
import { cn } from '@/lib/utils';

type AmountKey = Exclude<keyof PayrollBreakdown, 'contributions' | 'taxable'>;

const rows = employees;

/** Itemised deductions replace the single column when the table is wide. */
const columns: { key: AmountKey; label: string; show: string }[] = [
    { key: 'gross', label: 'Gross', show: 'hidden @lg:table-cell' },
    { key: 'sss', label: 'SSS', show: 'hidden @4xl:table-cell' },
    { key: 'philHealth', label: 'PhilHealth', show: 'hidden @4xl:table-cell' },
    { key: 'pagIbig', label: 'Pag-IBIG', show: 'hidden @4xl:table-cell' },
    { key: 'withholdingTax', label: 'Tax', show: 'hidden @4xl:table-cell' },
    {
        key: 'deductions',
        label: 'Deductions',
        show: 'hidden @lg:table-cell @4xl:hidden',
    },
];

const total = (key: AmountKey): number =>
    roundCentavo(rows.reduce((sum, { pay }) => sum + pay[key], 0));

/** A working preview: locking the run changes its state. */
export function PayrollPreview() {
    const [locked, setLocked] = useState(false);
    const LockIcon = locked ? LockKeyholeIcon : LockKeyholeOpenIcon;

    return (
        <div className="@container rounded-3xl border border-line bg-panel shadow-soft">
            <div className="flex flex-wrap items-center justify-between gap-4 border-b border-line p-5 sm:px-7">
                <div>
                    <p className="font-semibold">Payroll preview</p>
                    <p className="text-sm text-ink-soft" aria-live="polite">
                        {locked
                            ? 'Locked. Payslips generated for 5 employees.'
                            : 'December 2026, sample data, still editable'}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => setLocked((current) => !current)}
                    className={cn(
                        'inline-flex h-10 items-center gap-2 rounded-full px-5 text-sm font-semibold transition-colors',
                        locked
                            ? 'border border-line text-ink hover:border-ink/40'
                            : 'gold-fill text-[#0b0b0b]',
                    )}
                >
                    <LockIcon className="size-4" aria-hidden="true" />
                    {locked ? 'Unlock run' : 'Lock payroll'}
                </button>
            </div>
            <table className="w-full text-[15px]">
                <caption className="sr-only">
                    Sample payroll preview for five employees
                </caption>
                <thead>
                    <tr className="text-ink-soft">
                        <th
                            scope="col"
                            className="py-3.5 pl-5 text-left font-medium sm:pl-7"
                        >
                            Employee
                        </th>
                        {columns.map(({ key, label, show }) => (
                            <th
                                key={key}
                                scope="col"
                                className={cn(
                                    'py-3.5 text-right font-medium',
                                    show,
                                )}
                            >
                                {label}
                            </th>
                        ))}
                        <th
                            scope="col"
                            className="py-3.5 pr-5 text-right font-medium sm:pr-7"
                        >
                            Net pay
                        </th>
                    </tr>
                </thead>
                <tbody
                    className={cn(
                        'transition-opacity duration-300',
                        locked && 'opacity-75',
                    )}
                >
                    {rows.map(({ name, role, pay }) => (
                        <tr key={name} className="border-t border-line">
                            <th
                                scope="row"
                                className="py-3.5 pl-5 text-left font-semibold sm:pl-7"
                            >
                                {name}
                                <span className="block text-[13px] font-normal text-ink-soft">
                                    {role}
                                </span>
                            </th>
                            {columns.map(({ key, show }) => (
                                <td
                                    key={key}
                                    className={cn(
                                        'text-right tabular-nums',
                                        key !== 'gross' && 'text-ink-soft',
                                        show,
                                    )}
                                >
                                    {formatPeso(pay[key])}
                                </td>
                            ))}
                            <td className="pr-5 text-right font-semibold tabular-nums sm:pr-7">
                                {formatPeso(pay.net)}
                            </td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t border-ink/40 font-semibold">
                        <th
                            scope="row"
                            className="py-4 pl-5 text-left font-semibold sm:pl-7"
                        >
                            Total
                        </th>
                        {columns.map(({ key, show }) => (
                            <td
                                key={key}
                                className={cn('text-right tabular-nums', show)}
                            >
                                {formatPeso(total(key))}
                            </td>
                        ))}
                        <td className="pr-5 text-right text-gold-ink tabular-nums sm:pr-7">
                            {formatPeso(total('net'))}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
