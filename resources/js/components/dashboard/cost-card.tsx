import { formatPesoCompact } from '@/lib/format';
import { cn } from '@/lib/utils';
import { Card } from './card';

const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

export function CostCard({
    today,
    estimate,
    costs,
    className,
}: {
    today: string;
    estimate: string;
    /** Approved gross pay by month, null without a payroll. */
    costs: (string | null)[];
    className?: string;
}) {
    const current = Number(today.slice(5, 7)) - 1;
    const isEstimate = costs[current] === null;
    const amounts = costs.map((cost, index) =>
        Number(cost ?? (index === current ? estimate : 0)),
    );
    const amount = amounts[current];
    const highest = Math.max(...amounts);

    return (
        <Card
            title="Payroll cost"
            aside={`${today.slice(0, 4)}, gross`}
            className={className}
        >
            <p className="mt-3 text-2xl font-semibold tracking-[-0.03em] tabular-nums">
                {formatPesoCompact(amount)}
            </p>
            <ul className="sr-only">
                {months.map((month, index) =>
                    amounts[index] > 0 ? (
                        <li key={month}>
                            {month}: {formatPesoCompact(amounts[index])}
                            {costs[index] === null && ', estimate'}
                        </li>
                    ) : null,
                )}
            </ul>
            <div aria-hidden="true" className="mt-3 flex gap-1.5">
                {months.map((month, index) => {
                    const isCurrent = index === current;

                    return (
                        <div key={month} className="min-w-0 flex-1 text-center">
                            <div className="flex h-20 items-end border-b border-foreground/20">
                                {amounts[index] > 0 && (
                                    <span
                                        title={`${month}: ${formatPesoCompact(amounts[index])}`}
                                        className={cn(
                                            'w-full rounded-t-[4px]',
                                            isCurrent
                                                ? 'gold-mark'
                                                : 'bg-foreground/25',
                                        )}
                                        style={{
                                            height: `${Math.max(3, (amounts[index] / highest) * 100)}%`,
                                        }}
                                    />
                                )}
                            </div>
                            <span
                                className={cn(
                                    'mt-1.5 block text-[11px]',
                                    isCurrent
                                        ? 'font-semibold text-gold-ink'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {month}
                            </span>
                        </div>
                    );
                })}
            </div>
            <p className="mt-3 text-[13px] text-pretty text-muted-foreground">
                {!isEstimate
                    ? 'From approved payrolls, by payday.'
                    : amount > 0
                      ? `${months[current]} is an estimate until its payroll is approved.`
                      : 'The estimate for this month shows once you add employees.'}
            </p>
        </Card>
    );
}
