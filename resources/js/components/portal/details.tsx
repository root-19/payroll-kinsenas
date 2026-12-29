import type { ReactNode } from 'react';

export function Details({ children }: { children: ReactNode }) {
    return (
        <dl className="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2 2xl:grid-cols-3">
            {children}
        </dl>
    );
}

export function Detail({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 wrap-anywhere tabular-nums">
                {children || (
                    <span className="text-muted-foreground">Not set</span>
                )}
            </dd>
        </div>
    );
}
