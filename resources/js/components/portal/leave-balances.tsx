import type { Balance } from '@/lib/leave';
import { balanceParts, formatLeaveDays } from '@/lib/leave';

export type NamedBalance = Balance & { id: number; name: string };

/** The days left of each leave type, with where they come from. */
export function LeaveBalances({ balances }: { balances: NamedBalance[] }) {
    return (
        <dl className="divide-y text-sm">
            {balances.map((balance) => (
                <div
                    key={balance.id}
                    className="flex items-baseline justify-between gap-6 py-3"
                >
                    <dt className="min-w-0">
                        <span className="font-medium wrap-anywhere">
                            {balance.name}
                        </span>
                        {balance.is_set_up && (
                            <span className="block text-[13px] text-muted-foreground">
                                {[
                                    balanceParts(balance),
                                    balance.used > 0 && `${balance.used} used`,
                                    balance.pending > 0 &&
                                        `${balance.pending} waiting for approval`,
                                ]
                                    .filter(Boolean)
                                    .join('; ')}
                            </span>
                        )}
                    </dt>
                    <dd className="shrink-0 text-right tabular-nums">
                        {balance.is_set_up || balance.available !== 0 ? (
                            <span className="text-base font-semibold">
                                {formatLeaveDays(balance.available)}
                            </span>
                        ) : (
                            <span className="text-muted-foreground">
                                Not set up yet
                            </span>
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
