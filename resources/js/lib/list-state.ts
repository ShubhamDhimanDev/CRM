import type {
    ActiveListFilter,
    ListSchema,
    ListSort,
    ListState,
    SavedView,
} from '@/types';
import { filterTexts } from './list-filters';

export type FilterQuery = {
    filter: string;
    operator: string;
    value?: string | string[];
};

export type ListQuery = {
    view?: number;
    filters?: FilterQuery[] | '';
    sort?: string;
    columns?: string;
    search?: string;
};

function sortQuery(sort: ListSort | null): string {
    return sort ? `${sort.direction === 'desc' ? '-' : ''}${sort.column}` : '';
}

/** A filter as the server takes it. */
export function filterQuery({
    filter,
    operator,
    value,
}: ActiveListFilter): FilterQuery {
    const texts = filterTexts(value);

    if (texts.length === 0) {
        return { filter, operator };
    }

    return {
        filter,
        operator,
        value: Array.isArray(value) ? texts : texts[0],
    };
}

/**
 * The page address of a list (DES-0005 "URL and request format"). Without a
 * saved view only what differs from the defaults is named (no filters when
 * the list has default filters is an empty part). With one, every part is: a
 * part that is missing means "as saved", an empty one "none".
 */
export function listQuery(
    state: ListState,
    schema: ListSchema,
    view: number | null,
): ListQuery {
    const filters = state.filters.map(filterQuery);
    const sort = sortQuery(state.sort);
    const columns = state.columns.join(',');
    const search = state.search === '' ? {} : { search: state.search };

    if (view !== null) {
        return {
            view,
            filters: filters.length > 0 ? filters : '',
            sort,
            columns,
            ...search,
        };
    }

    const defaultFilters = schema.defaultFilters.map(filterQuery);
    const filtersChanged =
        JSON.stringify(filters) !== JSON.stringify(defaultFilters);

    return {
        ...(filtersChanged
            ? { filters: filters.length > 0 ? filters : '' }
            : {}),
        ...(sort !== sortQuery(schema.defaultSort) ? { sort } : {}),
        ...(columns !== schema.defaultColumns.join(',') ? { columns } : {}),
        ...search,
    };
}

/** The list without a saved view or any change. */
export function defaultListState(schema: ListSchema): ListState {
    return {
        filters: schema.defaultFilters,
        sort: schema.defaultSort,
        columns: schema.defaultColumns,
        search: '',
    };
}

/** What a saved view shows, leaving out what the schema no longer has. */
export function stateOfView(view: SavedView, schema: ListSchema): ListState {
    const columns = view.columns.filter((key) =>
        schema.columns.some((column) => column.key === key),
    );
    const hasSort = schema.columns.some(({ key }) => key === view.sort?.column);

    return {
        filters: view.filters.filter(({ filter }) =>
            schema.filters.some(({ key }) => key === filter),
        ),
        sort: hasSort ? view.sort : schema.defaultSort,
        columns: columns.length > 0 ? columns : schema.defaultColumns,
        search: '',
    };
}

/** Compares what a saved view keeps, so not the search. */
export function isSameListState(
    first: ListState,
    second: ListState,
    schema: ListSchema,
): boolean {
    return (
        JSON.stringify(listQuery({ ...first, search: '' }, schema, 0)) ===
        JSON.stringify(listQuery({ ...second, search: '' }, schema, 0))
    );
}
