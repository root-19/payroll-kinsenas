import type { ReactNode } from 'react';

/** Says what is missing and offers the next step. */
export function EmptyState({
    title,
    children,
    actions,
}: {
    title: string;
    children?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-start gap-1 rounded-lg border border-dashed px-5 py-8 sm:px-8 sm:py-10">
            <p className="font-medium">{title}</p>
            {children && (
                <p className="max-w-[65ch] text-sm text-muted-foreground">
                    {children}
                </p>
            )}
            {actions && (
                <div className="mt-4 flex flex-wrap gap-2">{actions}</div>
            )}
        </div>
    );
}
