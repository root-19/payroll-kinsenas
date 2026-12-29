import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ListFilters, SortDirection } from '@/types';

const SEARCH_DELAY = 300;

/** Query keys that change the order or page, not which records match. */
const VIEW_KEYS = ['page', 'sort', 'direction'];

export type ListState = {
    search: string;
    setSearch: (search: string) => void;
    values: ListFilters;
    setFilter: (key: string, value: string | null) => void;
    /** True when a search or filter from the address bar is active. */
    isFiltered: boolean;
    clear: () => void;
    sort: string;
    direction: SortDirection;
    sortBy: (sort: string) => void;
    goToPage: (page: number) => void;
    loading: boolean;
};

/**
 * Keeps search, filters, sorting and the page in the query string and lets the
 * server do the work. `keep` names filters that "Clear" leaves alone.
 */
export function useListState(
    filters: ListFilters,
    keep: string[] = [],
): ListState {
    const [path, queryString = ''] = usePage().url.split('?');
    const query = Object.fromEntries(new URLSearchParams(queryString));
    const [search, setSearchText] = useState(filters.search ?? '');
    const [pending, setPending] = useState(0);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    useEffect(() => () => clearTimeout(timer.current), []);

    const visit = (changes: Record<string, string | null>) => {
        clearTimeout(timer.current);

        const next = Object.entries({
            ...query,
            search,
            page: null,
            ...changes,
        }).filter(([, value]) => value !== null && value !== '');

        router.get(path, Object.fromEntries(next) as Record<string, string>, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setPending((count) => count + 1),
            onFinish: () => setPending((count) => count - 1),
        });
    };

    return {
        search,
        setSearch: (value) => {
            setSearchText(value);
            clearTimeout(timer.current);
            timer.current = setTimeout(
                () => visit({ search: value.trim() }),
                SEARCH_DELAY,
            );
        },
        values: filters,
        setFilter: (key, value) => visit({ [key]: value }),
        isFiltered: Object.keys(query).some(
            (key) => !VIEW_KEYS.includes(key) && !keep.includes(key),
        ),
        clear: () => {
            setSearchText('');
            visit(
                Object.fromEntries(
                    [...Object.keys(query), 'search']
                        .filter((key) => !keep.includes(key))
                        .map((key) => [key, null]),
                ),
            );
        },
        sort: filters.sort,
        direction: filters.direction,
        sortBy: (sort) =>
            visit({
                sort,
                direction:
                    sort === filters.sort && filters.direction === 'asc'
                        ? 'desc'
                        : 'asc',
            }),
        goToPage: (page) => visit({ page: String(page) }),
        loading: pending > 0,
    };
}
