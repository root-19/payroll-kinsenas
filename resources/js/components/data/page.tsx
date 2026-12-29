import { Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Page body with the title, an optional note and the main actions. Setup pages
 * also link to the next open step.
 */
export function Page({
    title,
    description,
    actions,
    className,
    children,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    const { setupNext } = usePage().props;

    return (
        <div className={cn('flex flex-1 flex-col gap-5 p-4 md:p-6', className)}>
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div className="min-w-0">
                    <h1 className="text-xl font-semibold tracking-tight">
                        {title}
                    </h1>
                    {description && (
                        <div className="mt-1 max-w-[90ch] text-sm text-pretty text-muted-foreground">
                            {description}
                        </div>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap gap-2">{actions}</div>
                )}
            </div>
            {setupNext && (
                <Link
                    href={setupNext.href}
                    className="inline-flex items-center gap-1.5 self-start text-sm font-medium underline-offset-4 hover:underline"
                >
                    Next step: {setupNext.action}
                    <ArrowRight className="size-4" aria-hidden="true" />
                </Link>
            )}
            {children}
        </div>
    );
}
