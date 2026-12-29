import { formatPeso } from '@/lib/format';
import { cn } from '@/lib/utils';

export type RunSummary = {
    id: number;
    type: 'regular' | 'thirteenth_month';
    type_label: string;
    status: 'draft' | 'submitted' | 'approved' | 'paid';
    status_label: string;
    period_start: string;
    period_end: string;
    payday: string;
    headcount: number;
    warning_count: number;
    gross: string;
    deductions: string;
    net: string;
};

/** Amounts come as decimal strings. */
export const peso = (amount: string): string =>
    formatPeso(Number(amount)).replace('₱-', '-₱');

export function RunStatus({ run }: { run: RunSummary }) {
    return (
        <span className={cn(run.status === 'submitted' && 'text-gold-ink')}>
            {run.status_label}
        </span>
    );
}

export function Figures({
    items,
    className,
}: {
    items: { label: string; value: string; strong?: boolean }[];
    className?: string;
}) {
    return (
        <dl
            className={cn(
                'grid grid-cols-2 gap-x-6 gap-y-4 rounded-lg border bg-card px-4 py-4 sm:px-5 lg:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]',
                className,
            )}
        >
            {items.map(({ label, value, strong }) => (
                <div key={label} className="min-w-0">
                    <dt className="text-sm text-muted-foreground">{label}</dt>
                    <dd
                        className={cn(
                            'mt-0.5 text-base font-medium tabular-nums sm:text-lg',
                            strong && 'font-semibold',
                        )}
                    >
                        {value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

const stamp = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
    timeZone: 'Asia/Manila',
});

/** 27 Dec 2026, 9:05 pm in Philippine time */
export const formatMoment = (at: string): string => stamp.format(new Date(at));
