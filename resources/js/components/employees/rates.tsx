import { formatPeso } from '@/lib/format';
import type { PayRates } from '@/lib/pay-rates';

export function Rates({ rates }: { rates: PayRates | null }) {
    return (
        <dl className="grid grid-cols-1 gap-x-8 gap-y-3 text-sm sm:grid-cols-3">
            {(
                [
                    ['Monthly equivalent', rates?.monthly],
                    ['Daily rate', rates?.daily],
                    ['Hourly rate', rates?.hourly],
                ] as const
            ).map(([label, rate]) => (
                <div key={label}>
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="mt-0.5 text-base font-medium tabular-nums">
                        {rate ? formatPeso(Number(rate)) : 'Not set'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
