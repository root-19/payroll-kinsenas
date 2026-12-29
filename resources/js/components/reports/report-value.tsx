import { formatMinutes, formatShortDate } from '@/lib/dates';
import { formatNumber, formatPeso } from '@/lib/format';
import type { ReportColumn, ReportValue } from '@/types';

const days = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });

export const isNumeric = ({ type }: ReportColumn): boolean =>
    ['count', 'days', 'minutes', 'money'].includes(type);

const format = ({ type }: ReportColumn, value: string | number): string => {
    switch (type) {
        case 'money':
            return formatPeso(Number(value));
        case 'date':
            return formatShortDate(String(value));
        case 'days':
            return days.format(Number(value));
        case 'count':
            return formatNumber(Number(value));
        case 'minutes':
            return formatMinutes(Number(value));
        default:
            return String(value);
    }
};

/** One cell of a report. Zeros and gaps are quiet, so the figures stand out. */
export function ReportCell({
    column,
    value,
    full,
}: {
    column: ReportColumn;
    value: ReportValue;
    /** The unmasked government number, once asked for. */
    full?: string | null;
}) {
    if (value === null || value === undefined) {
        return column.type === 'private' ? (
            <span className="text-gold-ink">Missing</span>
        ) : (
            <span className="text-muted-foreground">
                <span aria-hidden="true">–</span>
                <span className="sr-only">None</span>
            </span>
        );
    }

    if (full) {
        return <span className="whitespace-nowrap">{full}</span>;
    }

    return value === 0 ? (
        <span className="text-muted-foreground">{format(column, value)}</span>
    ) : (
        <span className={isNumeric(column) ? 'whitespace-nowrap' : undefined}>
            {format(column, value)}
        </span>
    );
}
