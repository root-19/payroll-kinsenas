import type { InertiaLinkProps } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/** Steps through a list that has the newest first. */
export function Pager({
    page,
    lastPage,
    href,
}: {
    page: number;
    lastPage: number;
    href: (page: number) => NonNullable<InertiaLinkProps['href']>;
}) {
    if (lastPage <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-end gap-3 text-sm">
            <span className="text-muted-foreground">
                Page {page} of {lastPage}
            </span>
            {page > 1 && (
                <Button asChild variant="outline" size="sm">
                    <Link href={href(page - 1)}>Newer</Link>
                </Button>
            )}
            {page < lastPage && (
                <Button asChild variant="outline" size="sm">
                    <Link href={href(page + 1)}>Older</Link>
                </Button>
            )}
        </div>
    );
}
