import type { BalanceEffect } from '@/lib/leave';
import { formatLeaveDays } from '@/lib/leave';

/** The balance before and after a request, one line for each year. */
export function BalanceEffects({ balances }: { balances: BalanceEffect[] }) {
    return (
        <dl className="grid gap-3 text-sm">
            {balances.map(({ year, days, available, after, is_set_up }) => (
                <div key={year}>
                    <dt className="text-muted-foreground">
                        Balance for {year}
                    </dt>
                    <dd className="mt-0.5 tabular-nums">
                        {formatLeaveDays(available)} available, {days} used by
                        this request,{' '}
                        <span className="font-medium">
                            {after < 0
                                ? `${formatLeaveDays(-after)} short`
                                : `${formatLeaveDays(after)} left`}
                        </span>
                        {!is_set_up && '. Not set up yet'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
