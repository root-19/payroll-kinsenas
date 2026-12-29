import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { SortDirection } from '@/types';

export type Column<T> = {
    key: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Column the server sorts by, when the list can be sorted by this one. */
    sort?: string;
    align?: 'right';
    /** Leave the value out on phones, for example when it is usually empty. */
    hideOnPhone?: boolean;
    className?: string;
};

/**
 * A table that turns into a stacked list on phones. The first column is the
 * name of the row.
 */
export function DataTable<T extends { id: number }>({
    label,
    columns,
    rows,
    sort,
    direction,
    onSort,
    loading = false,
    actions,
    totals,
}: {
    label: string;
    columns: Column<T>[];
    rows: T[];
    sort?: string;
    direction?: SortDirection;
    onSort?: (sort: string) => void;
    loading?: boolean;
    actions?: (row: T) => ReactNode;
    /** Last row, by column key. It adds up all pages, not only this one. */
    totals?: Record<string, ReactNode>;
}) {
    return (
        <div className="overflow-x-auto rounded-lg border bg-card">
            {/* Explicit roles keep the table readable to screen readers when
                the phone layout changes its display. */}
            <table
                role="table"
                aria-label={label}
                aria-busy={loading}
                className={cn(
                    'block w-full text-sm transition-opacity md:table',
                    columns.length > 8 && 'md:max-2xl:[&_:is(td,th)]:px-2.5',
                    // Very wide tables, so that the last amounts stay in view.
                    columns.length > 12 &&
                        'md:text-xs md:[&_:is(td,th)]:px-2 md:[&_td:first-child]:min-w-36',
                    loading && 'opacity-50',
                )}
            >
                <thead role="rowgroup" className="hidden md:table-header-group">
                    <tr role="row" className="border-b text-left">
                        {columns.map((column) => {
                            const isSorted =
                                column.sort && column.sort === sort;
                            const SortIcon = !isSorted
                                ? ArrowUpDown
                                : direction === 'desc'
                                  ? ArrowDown
                                  : ArrowUp;

                            return (
                                <th
                                    key={column.key}
                                    role="columnheader"
                                    scope="col"
                                    aria-sort={
                                        isSorted
                                            ? direction === 'desc'
                                                ? 'descending'
                                                : 'ascending'
                                            : undefined
                                    }
                                    className={cn(
                                        'px-4 py-2.5 font-medium whitespace-nowrap text-muted-foreground',
                                        column.align === 'right' &&
                                            'text-right',
                                    )}
                                >
                                    {column.sort && onSort ? (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onSort(column.sort ?? '')
                                            }
                                            className={cn(
                                                '-mx-1 inline-flex items-center gap-1.5 rounded px-1 outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring',
                                                isSorted && 'text-foreground',
                                            )}
                                        >
                                            {column.header}
                                            <SortIcon
                                                className={cn(
                                                    'size-3.5 print:hidden',
                                                    !isSorted && 'opacity-50',
                                                )}
                                                aria-hidden="true"
                                            />
                                        </button>
                                    ) : (
                                        column.header
                                    )}
                                </th>
                            );
                        })}
                        {actions && (
                            <th role="columnheader" scope="col">
                                <span className="sr-only">Actions</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody
                    role="rowgroup"
                    className="block divide-y md:table-row-group"
                >
                    {rows.map((row) => (
                        <tr
                            key={row.id}
                            role="row"
                            className="relative block px-4 py-3 hover:bg-muted/40 md:table-row md:p-0"
                        >
                            {columns.map((column, index) => (
                                <td
                                    key={column.key}
                                    role="cell"
                                    data-label={column.header}
                                    className={cn(
                                        'wrap-anywhere md:table-cell md:px-4 md:py-2.5 md:align-middle md:wrap-break-word',
                                        index === 0
                                            ? 'block pr-20 pb-1 font-medium'
                                            : 'flex justify-between gap-6 py-0.5 text-right before:shrink-0 before:text-muted-foreground before:content-[attr(data-label)] md:text-left md:before:content-none',
                                        column.hideOnPhone && 'max-md:hidden',
                                        column.align === 'right' &&
                                            'tabular-nums md:text-right',
                                        column.className,
                                    )}
                                >
                                    {column.cell(row)}
                                </td>
                            ))}
                            {actions && (
                                <td
                                    role="cell"
                                    className="absolute top-2 right-2 md:static md:w-px md:px-3 md:py-1.5 md:whitespace-nowrap"
                                >
                                    <div className="flex justify-end">
                                        {actions(row)}
                                    </div>
                                </td>
                            )}
                        </tr>
                    ))}
                </tbody>
                {totals && (
                    <tfoot
                        role="rowgroup"
                        className="block border-t-2 font-medium md:table-footer-group"
                    >
                        <tr
                            role="row"
                            className="block px-4 py-3 md:table-row md:p-0"
                        >
                            {columns.map((column, index) => (
                                <td
                                    key={column.key}
                                    role="cell"
                                    data-label={column.header}
                                    className={cn(
                                        'md:table-cell md:px-4 md:py-2.5',
                                        index === 0
                                            ? 'block pb-1'
                                            : 'flex justify-between gap-6 py-0.5 text-right before:shrink-0 before:font-normal before:text-muted-foreground before:content-[attr(data-label)] md:text-left md:before:content-none',
                                        index > 0 &&
                                            totals[column.key] === undefined &&
                                            'max-md:hidden',
                                        column.align === 'right' &&
                                            'tabular-nums md:text-right',
                                    )}
                                >
                                    {index === 0 ? 'Total' : totals[column.key]}
                                </td>
                            ))}
                            {actions && <td className="max-md:hidden" />}
                        </tr>
                    </tfoot>
                )}
            </table>
        </div>
    );
}
