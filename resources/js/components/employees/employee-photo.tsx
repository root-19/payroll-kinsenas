import { cn } from '@/lib/utils';

/** The photo, or the initials when there is none. Decorative: the name is next to it. */
export function EmployeePhoto({
    name,
    url,
    className,
}: {
    name: string;
    url: string | null;
    className?: string;
}) {
    const initials = name
        .split(/[\s,]+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');

    return (
        <span
            aria-hidden="true"
            className={cn(
                'grid size-8 shrink-0 place-items-center overflow-hidden rounded-full bg-muted text-xs font-medium text-muted-foreground',
                className,
            )}
        >
            {url ? (
                <img
                    src={url}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                />
            ) : (
                initials
            )}
        </span>
    );
}
