import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function Container({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto w-full max-w-[1848px] px-5 sm:px-8 lg:px-12 xl:px-16 2xl:px-20',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** Title at left; on wide screens the introduction sits beside it. */
export function SectionHeading({
    id,
    title,
    children,
    className,
}: {
    id: string;
    title: string;
    children?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'grid gap-x-16 gap-y-5',
                children && 'xl:grid-cols-[1.5fr_1fr] xl:items-end',
                className,
            )}
        >
            <h2
                id={id}
                className="text-[2.125rem] leading-[1.06] font-medium tracking-[-0.04em] sm:text-5xl lg:text-[3.5rem] 2xl:text-[4.5rem]"
            >
                {title}
            </h2>
            {children && (
                <p className="max-w-[58ch] text-lg leading-relaxed text-ink-soft 2xl:text-xl 2xl:leading-relaxed">
                    {children}
                </p>
            )}
        </div>
    );
}

export function Panel({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'rounded-3xl border border-line bg-panel shadow-soft',
                className,
            )}
        >
            {children}
        </div>
    );
}
