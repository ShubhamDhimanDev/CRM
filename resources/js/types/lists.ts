import type { CursorPaginated } from './access';

/**
 * The props of a list page (DES-0005 "List registry", TASK-0042). Every
 * module's list sends them and renders `ListView`; the backend comes with
 * PLAN-0001 row 54.
 */

/** `App\Modules\Platform\Enums\FilterOperator`. */
export type FilterOperator =
    | 'equals'
    | 'not_equals'
    | 'contains'
    | 'starts_with'
    | 'lt'
    | 'lte'
    | 'gt'
    | 'gte'
    | 'between'
    | 'on'
    | 'before'
    | 'after'
    | 'today'
    | 'last_days'
    | 'next_days'
    | 'is_any_of'
    | 'has_any_of'
    | 'has_all_of'
    | 'has_none_of'
    | 'is_true'
    | 'is_false'
    | 'empty'
    | 'not_empty';

export type ListFieldType =
    | 'text'
    | 'number'
    | 'money'
    | 'date'
    | 'select'
    | 'multi'
    | 'boolean'
    | 'user'
    | 'team'
    | 'tag';

export type ListOption = { value: string; label: string };

/** A filter the user may add, a custom field (`cf.<key>`) included. */
export type ListFilterDefinition = {
    key: string;
    label: string;
    type: ListFieldType;
    operators: FilterOperator[];
    /**
     * The values to choose from, for the types that have them. For `tag`,
     * only the tags the active filters name: the others are searched for.
     */
    options: ListOption[] | null;
};

export type ListColumnDefinition = {
    key: string;
    label: string;
    type: ListFieldType;
    sortable: boolean;
};

export type ListSort = { column: string; direction: 'asc' | 'desc' };

/** What the user may filter and show. */
export type ListSchema = {
    key: string;
    /** Whether the list has a search box. */
    searchable: boolean;
    columns: ListColumnDefinition[];
    filters: ListFilterDefinition[];
    defaultColumns: string[];
    defaultSort: ListSort | null;
    /** Applied when the address names no filters and no saved view is open. */
    defaultFilters: ActiveListFilter[];
};

/** One value, or a list for a range (`[from, to]`) and for several options. */
export type ListFilterValue = string | number | (string | number)[] | null;

export type ActiveListFilter = {
    filter: string;
    operator: FilterOperator;
    value?: ListFilterValue;
};

/** What the list shows now, as the server understood the address. */
export type ListState = {
    /** Combined with "and". */
    filters: ActiveListFilter[];
    sort: ListSort | null;
    /** Column keys in display order. */
    columns: string[];
    /** What the search box holds; empty for none. */
    search: string;
};

export type SavedView = Omit<ListState, 'search'> & {
    id: number;
    name: string;
    visibility: 'personal' | 'shared';
};

/** A labelled value of a select, multi-select, tag, user or team column. */
export type ListLabel = {
    label: string;
    colour?: string | null;
    /** The key behind the label, where a page needs it. */
    value?: string;
};

export type ListCellValue = string | number | boolean | ListLabel[] | null;

export type ListRow = {
    id: number;
    /** Keyed by column key. Dates are `YYYY-MM-DD` or ISO 8601. */
    cells: Record<string, ListCellValue>;
};

export type ListPageProps<TRow extends ListRow = ListRow> = {
    listSchema: ListSchema;
    listState: ListState;
    /** Missing while a deferred prop loads. */
    rows?: CursorPaginated<TRow>;
    views: SavedView[];
    activeView: number | null;
    /** Filter and column keys that no longer exist and were left out. */
    staleFilters: string[];
    /** Whether the user may save views everyone can open. */
    canShareViews: boolean;
};
