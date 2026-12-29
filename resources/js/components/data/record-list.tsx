import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { SelectInput } from '@/components/data/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { ListState } from '@/hooks/use-list-state';
import type { Paginated, SelectOption } from '@/types';

/** Radix selects cannot hold an empty value, so "all" stands for no filter. */
const ALL = 'all';

export type ListFilter = {
    key: string;
    label: string;
    options: SelectOption[];
    /** Text of the choice that turns the filter off. Leave out if one is always set. */
    allLabel?: string;
};

export const statusFilter: ListFilter = {
    key: 'status',
    label: 'Status',
    allLabel: 'Any status',
    options: [
        { value: 'active', label: 'Active' },
        { value: 'inactive', label: 'Inactive' },
    ],
};

/**
 * Search, filters, table and pages for one list. Shows `empty` when there is
 * nothing to list yet, and a separate message when the filters match nothing.
 */
export function RecordList<T extends { id: number }>({
    label,
    list,
    records,
    columns,
    filters = [],
    searchLabel,
    empty,
    isEmpty,
    actions,
    totals,
}: {
    /** Plural name in lower case, such as "departments". */
    label: string;
    list: ListState;
    records: Paginated<T>;
    columns: Column<T>[];
    filters?: ListFilter[];
    /** Leave out for a list that cannot be searched. */
    searchLabel?: string;
    empty: ReactNode;
    /** Set this when a filter that is always on can hide existing records. */
    isEmpty?: boolean;
    actions?: (row: T) => ReactNode;
    totals?: Record<string, ReactNode>;
}) {
    if (isEmpty ?? (records.total === 0 && !list.isFiltered)) {
        // Filters that are always on, such as the year, stay reachable.
        const alwaysOn = filters.filter(({ allLabel }) => !allLabel);

        return (
            <div className="grid gap-4">
                {alwaysOn.length > 0 && (
                    <div className="flex">
                        <Filters filters={alwaysOn} list={list} />
                    </div>
                )}
                {empty}
            </div>
        );
    }

    return (
        <div className="grid min-w-0 gap-4">
            <div
                className="flex flex-wrap items-center gap-2 print:hidden"
                role="search"
            >
                {searchLabel && (
                    <div className="relative w-full sm:w-72">
                        <Search
                            className="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            type="search"
                            value={list.search}
                            onChange={(event) =>
                                list.setSearch(event.target.value)
                            }
                            placeholder={searchLabel}
                            aria-label={searchLabel}
                            maxLength={100}
                            className="pl-9"
                        />
                    </div>
                )}
                <Filters filters={filters} list={list} />
                {list.isFiltered && (
                    <Button type="button" variant="ghost" onClick={list.clear}>
                        Clear
                    </Button>
                )}
                {list.loading && <Spinner className="text-muted-foreground" />}
            </div>

            {records.total === 0 ? (
                <EmptyState
                    title={`No ${label} match your search or filters`}
                    actions={
                        <Button
                            type="button"
                            variant="outline"
                            onClick={list.clear}
                        >
                            Clear search and filters
                        </Button>
                    }
                />
            ) : (
                <>
                    <DataTable
                        label={label}
                        columns={columns}
                        rows={records.data}
                        sort={list.sort}
                        direction={list.direction}
                        onSort={list.sortBy}
                        loading={list.loading}
                        actions={actions}
                        totals={totals}
                    />
                    <Pagination records={records} list={list} label={label} />
                </>
            )}
        </div>
    );
}

function Filters({
    filters,
    list,
}: {
    filters: ListFilter[];
    list: ListState;
}) {
    return filters.map(({ key, label, options, allLabel }) => (
        <SelectInput
            key={key}
            aria-label={label}
            className="w-auto max-w-full min-w-36 max-sm:flex-1"
            value={list.values[key] ?? ALL}
            onValueChange={(value) =>
                list.setFilter(key, value === ALL ? null : value)
            }
            options={[
                ...(allLabel ? [{ value: ALL, label: allLabel }] : []),
                ...options,
            ]}
        />
    ));
}

function Pagination<T>({
    records,
    list,
    label,
}: {
    records: Paginated<T>;
    list: ListState;
    label: string;
}) {
    const {
        current_page: page,
        last_page: lastPage,
        from,
        to,
        total,
    } = records;

    return (
        <nav
            aria-label={`Pages of ${label}`}
            className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
        >
            <p aria-live="polite">
                {lastPage > 1
                    ? `${from} to ${to} of ${total}`
                    : `${total} total`}
            </p>
            {lastPage > 1 && (
                <div className="flex items-center gap-2 print:hidden">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page <= 1 || list.loading}
                        onClick={() => list.goToPage(page - 1)}
                    >
                        <ChevronLeft />
                        Previous
                    </Button>
                    <span className="px-1">
                        Page {page} of {lastPage}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page >= lastPage || list.loading}
                        onClick={() => list.goToPage(page + 1)}
                    >
                        Next
                        <ChevronRight />
                    </Button>
                </div>
            )}
        </nav>
    );
}
