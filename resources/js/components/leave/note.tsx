import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A line that needs attention, in the style of the employee profile. */
export function Note({
    className,
    children,
    ...props
}: {
    className?: string;
    children: ReactNode;
    role?: 'alert' | 'status';
}) {
    return (
        <div
            className={cn(
                'rounded-lg border border-gold-ink/40 px-4 py-3 text-sm',
                className,
            )}
            {...props}
        >
            {children}
        </div>
    );
}
