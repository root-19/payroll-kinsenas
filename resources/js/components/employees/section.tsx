import type { ReactNode } from 'react';

/** One titled part of the employee form or profile. */
export function Section({
    title,
    note,
    children,
}: {
    title: string;
    note?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-label={title}
            className="grid gap-x-8 gap-y-4 border-b px-5 py-6 last:border-b-0 lg:grid-cols-[14rem_minmax(0,1fr)]"
        >
            <div>
                <h2 className="font-medium">{title}</h2>
                {note && (
                    <div className="mt-1 text-sm text-muted-foreground">
                        {note}
                    </div>
                )}
            </div>
            <div className="min-w-0">{children}</div>
        </section>
    );
}
