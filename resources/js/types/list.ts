/** A Laravel paginator as sent to the page. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

export type SortDirection = 'asc' | 'desc';

/** Filter values as read by the server. Null means not set. */
export type ListFilters = {
    search: string | null;
    sort: string;
    direction: SortDirection;
    [key: string]: string | null;
};

export type SelectOption = {
    value: string;
    label: string;
};
