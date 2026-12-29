import type { ReactNode } from 'react';
import { formatPeso } from '@/lib/format';
import { cn } from '@/lib/utils';

export function Card({
    title,
    aside,
    children,
    className,
}: {
    title: string;
    aside?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            aria-label={title}
            className={cn(
                'min-w-0 rounded-2xl border bg-card p-4 sm:p-5 dark:bg-[#1a1a1a]',
                className,
            )}
        >
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="text-[15px] font-semibold">{title}</h2>
                {aside && (
                    <div className="text-right text-[13px] text-muted-foreground">
                        {aside}
                    </div>
                )}
            </div>
            {children}
        </section>
    );
}

export const peso = (amount: string): string => formatPeso(Number(amount));

export const textLink =
    'text-foreground underline underline-offset-4 hover:decoration-2';
