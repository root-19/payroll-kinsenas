import type { FeatureItem } from '@/content/landing/features';
import { cn } from '@/lib/utils';

/** Icon, name and one line of detail. Layout comes from the parent. */
export function FeatureList({
    items,
    className,
    itemClassName,
}: {
    items: FeatureItem[];
    className?: string;
    itemClassName?: string;
}) {
    return (
        <ul className={cn('grid gap-x-8 gap-y-6', className)}>
            {items.map(({ icon: Icon, name, detail }) => (
                <li key={name} className={cn('flex gap-3.5', itemClassName)}>
                    <Icon
                        className="mt-0.5 size-5 shrink-0 text-ink-soft"
                        strokeWidth={1.75}
                        aria-hidden="true"
                    />
                    <div>
                        <p className="font-semibold tracking-[-0.01em]">
                            {name}
                        </p>
                        <p className="mt-0.5 text-[15px] leading-normal text-ink-soft">
                            {detail}
                        </p>
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function FeatureHeading({
    title,
    children,
    className,
    wide = false,
}: {
    title: string;
    /** Put the description beside the title on wide screens. */
    wide?: boolean;
    children: string;
    className?: string;
}) {
    return (
        <div
            className={cn(
                wide &&
                    'xl:grid xl:grid-cols-[1.5fr_1fr] xl:items-end xl:gap-16',
                className,
            )}
        >
            <h3 className="text-[1.75rem] leading-tight font-medium tracking-[-0.035em] sm:text-4xl 2xl:text-5xl">
                {title}
            </h3>
            <p className="mt-3 max-w-xl text-[17px] leading-relaxed text-ink-soft">
                {children}
            </p>
        </div>
    );
}
