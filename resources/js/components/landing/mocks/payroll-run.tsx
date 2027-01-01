import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { cutoff, employees } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';
import { roundCentavo } from '@/lib/ph-payroll';
import { cn } from '@/lib/utils';
import { KinsenaMark } from '../logo';

/**
 * The payroll run page of the app (resources/js/pages/payroll/show.tsx) with
 * sample data. The statuses, buttons and notes are the ones the app uses.
 */
const stages = [
    {
        status: 'Draft',
        action: 'Submit for approval',
        note: 'The figures can still change.',
    },
    {
        status: 'Waiting for approval',
        action: 'Approve',
        note: 'Approving locks the figures and releases the payslips.',
    },
    {
        status: 'Approved',
        action: 'Mark as paid',
        note: 'Figures locked. Employees can now open their payslips.',
    },
    {
        status: 'Paid',
        action: 'Reopen',
        note: 'Recorded as paid. The money goes out through your bank.',
    },
] as const;

const sidebar = [
    'Dashboard',
    'Employees',
    'Daily Attendance',
    'Overtime',
    'Leave Requests',
    'Payroll Runs',
    'Loans',
    'Reports',
];

/** Notes the app writes in its "To check" column. */
const toCheck: Record<string, string> = {
    'Ramon Dizon':
        'Overtime is waiting for approval and is not paid yet: 22 Dec.',
    'Noel Bautista': 'A time in or time out is missing: 18 Dec.',
};

const total = (key: 'gross' | 'deductions' | 'net' | 'employer'): number =>
    roundCentavo(employees.reduce((sum, { run }) => sum + run[key], 0));

const figures = [
    { label: 'Employees', value: String(employees.length) },
    { label: 'Gross pay', value: formatPeso(total('gross')) },
    { label: 'Deductions', value: formatPeso(total('deductions')) },
    { label: 'Net pay', value: formatPeso(total('net')), strong: true },
    {
        label: 'Employer contributions',
        value: formatPeso(total('employer')),
        wide: true,
    },
];

const amountCell = 'hidden py-3 text-right tabular-nums @md:table-cell';

export function PayrollRun({ className }: { className?: string }) {
    const [stage, setStage] = useState(0);
    const { status, action, note } = stages[stage];
    const isDraft = stage === 0;

    return (
        <div
            className={cn(
                '@container/window overflow-hidden rounded-2xl border border-line bg-panel shadow-soft sm:rounded-3xl',
                className,
            )}
        >
            <div className="flex items-center gap-2.5 border-b border-line px-4 py-3 text-[13px] text-ink-soft sm:px-5">
                <KinsenaMark className="size-5 text-ink" />
                <span className="font-semibold text-ink">Kinsena</span>
                <span aria-hidden="true">/</span>
                <span>Payroll</span>
                <span className="ml-auto rounded-full border border-line px-2.5 py-0.5 text-xs">
                    Sample data
                </span>
            </div>
            <div className="flex">
                <ul
                    aria-hidden="true"
                    className="hidden w-48 shrink-0 space-y-0.5 border-r border-line p-3 text-sm text-ink-soft @4xl/window:block"
                >
                    {sidebar.map((item) => (
                        <li
                            key={item}
                            className={cn(
                                'rounded-lg px-3 py-2',
                                item === 'Payroll Runs' &&
                                    'bg-ink/8 font-semibold text-ink',
                            )}
                        >
                            {item}
                        </li>
                    ))}
                </ul>

                <div className="@container min-w-0 flex-1 p-4 sm:p-6">
                    <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
                        <div className="min-w-0">
                            <p className="text-lg font-semibold tracking-[-0.02em] sm:text-xl">
                                Payroll, {cutoff.period}
                            </p>
                            <p
                                className="mt-1 text-sm text-ink-soft"
                                aria-live="polite"
                            >
                                <span
                                    className={cn(
                                        'font-medium',
                                        stage === 1
                                            ? 'text-gold-ink'
                                            : 'text-ink',
                                    )}
                                >
                                    {status}
                                </span>
                                . Payday {cutoff.payday}. {note}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() =>
                                setStage((stage + 1) % stages.length)
                            }
                            className={cn(
                                'inline-flex h-10 shrink-0 items-center gap-2 rounded-full px-5 text-sm font-semibold transition-colors',
                                stage === 3
                                    ? 'border border-line text-ink hover:border-ink/40'
                                    : 'gold-fill text-[#0b0b0b]',
                            )}
                        >
                            {action}
                        </button>
                    </div>

                    <ol
                        aria-label="Steps of a payroll run"
                        className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-[13px]"
                    >
                        {stages.map((item, index) => (
                            <li
                                key={item.status}
                                aria-current={
                                    index === stage ? 'step' : undefined
                                }
                                className={cn(
                                    'flex items-center gap-1.5',
                                    index === stage
                                        ? 'font-semibold text-ink'
                                        : 'text-ink-soft',
                                )}
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'grid size-4 place-items-center rounded-full',
                                        index < stage
                                            ? 'bg-gold text-[#0b0b0b]'
                                            : index === stage
                                              ? 'border-2 border-gold-ink'
                                              : 'border border-ink/30',
                                    )}
                                >
                                    {index < stage && (
                                        <CheckIcon
                                            className="size-2.5"
                                            strokeWidth={4}
                                        />
                                    )}
                                </span>
                                {item.status}
                            </li>
                        ))}
                    </ol>

                    <dl className="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 rounded-xl border border-line bg-raised p-4 @2xl:grid-cols-5">
                        {figures.map(({ label, value, strong, wide }) => (
                            <div
                                key={label}
                                className={cn(
                                    'min-w-0',
                                    wide && 'col-span-2 @2xl:col-span-1',
                                )}
                            >
                                <dt className="text-[13px] text-ink-soft">
                                    {label}
                                </dt>
                                <dd
                                    className={cn(
                                        'mt-0.5 font-medium tabular-nums @lg:text-lg',
                                        strong && 'font-semibold text-gold-ink',
                                    )}
                                >
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <table className="mt-3 w-full text-sm">
                        <caption className="sr-only">
                            Sample payroll run for five employees
                        </caption>
                        <thead>
                            <tr className="text-[13px] text-ink-soft">
                                <th
                                    scope="col"
                                    className="py-3 text-left font-medium"
                                >
                                    Name
                                </th>
                                <th
                                    scope="col"
                                    className="hidden py-3 pl-4 text-left font-medium @2xl:table-cell"
                                >
                                    Position
                                </th>
                                <th
                                    scope="col"
                                    className={cn(amountCell, 'font-medium')}
                                >
                                    Gross pay
                                </th>
                                <th
                                    scope="col"
                                    className={cn(amountCell, 'font-medium')}
                                >
                                    Deductions
                                </th>
                                <th
                                    scope="col"
                                    className="py-3 text-right font-medium"
                                >
                                    Net pay
                                </th>
                                <th
                                    scope="col"
                                    className="hidden w-[30%] py-3 pl-6 text-left font-medium @3xl:table-cell"
                                >
                                    To check
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {employees.map(
                                ({ name, number, role, department, run }) => (
                                    <tr
                                        key={name}
                                        className="border-t border-line align-top"
                                    >
                                        <th
                                            scope="row"
                                            className="py-3 text-left font-semibold"
                                        >
                                            {name}
                                            <span className="block text-[13px] font-normal text-ink-soft">
                                                {number}
                                            </span>
                                        </th>
                                        <td className="hidden py-3 pl-4 @2xl:table-cell">
                                            {role}
                                            <span className="block text-[13px] text-ink-soft">
                                                {department}
                                            </span>
                                        </td>
                                        <td className={amountCell}>
                                            {formatPeso(run.gross)}
                                        </td>
                                        <td
                                            className={cn(
                                                amountCell,
                                                'text-ink-soft',
                                            )}
                                        >
                                            {formatPeso(run.deductions)}
                                        </td>
                                        <td className="py-3 text-right font-semibold tabular-nums">
                                            {formatPeso(run.net)}
                                        </td>
                                        <td className="hidden py-3 pl-6 text-[13px] leading-snug text-ink-soft @3xl:table-cell">
                                            {isDraft && toCheck[name]}
                                        </td>
                                    </tr>
                                ),
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
