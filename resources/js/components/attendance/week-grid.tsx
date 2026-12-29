import type { ReactNode } from 'react';
import { formatDayMonth, formatWeekday } from '@/lib/dates';
import { cn } from '@/lib/utils';

export type WeekGridRow = {
    id: number;
    name: string;
    detail?: string | null;
};

/** Employees by days, Monday first. It scrolls sideways on phones. */
export function WeekGrid<T extends WeekGridRow>({
    label,
    dates,
    rows,
    today,
    dateNote,
    cell,
    footer,
}: {
    label: string;
    dates: string[];
    rows: T[];
    today: string;
    dateNote?: (date: string) => ReactNode;
    cell: (row: T, date: string, index: number) => ReactNode;
    /** One line per shift with something for each day, such as a count. */
    footer: { key: string; label: string; cells: ReactNode[] }[];
}) {
    const name = 'sticky left-0 z-10 bg-card text-left';

    return (
        <div className="overflow-x-auto rounded-lg border bg-card">
            <table
                aria-label={label}
                className="w-full min-w-[52rem] table-fixed text-sm"
            >
                <thead>
                    <tr className="border-b align-bottom">
                        <th
                            scope="col"
                            className={cn(
                                name,
                                'w-32 px-3 py-2.5 font-medium text-muted-foreground sm:w-52 sm:px-4',
                            )}
                        >
                            Name
                        </th>
                        {dates.map((date) => (
                            <th
                                key={date}
                                scope="col"
                                aria-current={
                                    date === today ? 'date' : undefined
                                }
                                className="px-1.5 py-2.5 text-left font-medium"
                            >
                                <span
                                    className={cn(
                                        date === today && 'text-gold-ink',
                                    )}
                                >
                                    {formatWeekday(date).slice(0, 3)}
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        {formatDayMonth(date)}
                                    </span>
                                </span>
                                {dateNote?.(date)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row) => (
                        <tr key={row.id}>
                            <th
                                scope="row"
                                className={cn(
                                    name,
                                    'px-3 py-1.5 font-medium wrap-anywhere sm:px-4',
                                )}
                            >
                                {row.name}
                                {row.detail && (
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        {row.detail}
                                    </span>
                                )}
                            </th>
                            {dates.map((date, index) => (
                                <td key={date} className="px-1 py-1.5">
                                    {cell(row, date, index)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
                {footer.length > 0 && (
                    <tfoot className="border-t-2">
                        {footer.map(({ key, label: shift, cells }) => (
                            <tr key={key}>
                                <th
                                    scope="row"
                                    className={cn(
                                        name,
                                        'px-3 py-1.5 font-normal text-muted-foreground sm:px-4',
                                    )}
                                >
                                    {shift}
                                </th>
                                {cells.map((content, index) => (
                                    <td
                                        key={dates[index]}
                                        className="px-2.5 py-1.5 tabular-nums"
                                    >
                                        {content}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tfoot>
                )}
            </table>
        </div>
    );
}

/** Shifts are told apart by shade as well as by name. */
const SHADES = [
    'border-gold-ink/60 bg-gold-ink/20',
    'border-foreground/40 bg-foreground/15',
    'border-foreground/70 bg-foreground text-background',
    'border-gold-ink/70 border-double bg-card',
    'border-foreground/50 bg-card',
    'border-gold-ink border-dashed bg-card',
];

export const shiftShade = (index: number): string =>
    SHADES[Math.max(0, index) % SHADES.length];

export const restShade = 'border-dashed border-border text-muted-foreground';

/** Opening shift to Opening, as the cells are narrow. */
export const shortShift = (name: string): string =>
    name.replace(/\s+shift$/i, '') || name;
