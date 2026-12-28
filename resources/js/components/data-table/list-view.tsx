import { Bookmark } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { CursorPagination } from '@/components/cursor-pagination';
import { ColumnPicker } from '@/components/data-table/column-picker';
import { DataTable } from '@/components/data-table/data-table';
import type { CellRenderers } from '@/components/data-table/data-table';
import { DataTableSkeleton } from '@/components/data-table/data-table-skeleton';
import { ListSearch } from '@/components/data-table/list-search';
import { EmptyState } from '@/components/empty-state';
import { FilterBar } from '@/components/filters/filter-bar';
import { SaveViewDialog } from '@/components/filters/save-view-dialog';
import { SavedViewActions } from '@/components/filters/saved-view-actions';
import { SavedViewPicker } from '@/components/filters/saved-view-picker';
import { Button } from '@/components/ui/button';
import { useListNavigation } from '@/hooks/use-list-navigation';
import { isSameListState, stateOfView } from '@/lib/list-state';
import type { ListColumnDefinition, ListPageProps, ListRow } from '@/types';

type Props<TRow extends ListRow> = ListPageProps<TRow> & {
    /** The list's address without a query string: `index.url()`. */
    url: string;
    /** The records in lower case, such as "deals". */
    recordsLabel: string;
    /** Custom cells by column key; keep it outside the component. */
    renderers?: CellRenderers<TRow>;
    /** Buttons at the end of the toolbar, such as an export. */
    actions?: ReactNode;
    /** Shown when there are no records at all, such as an "Add a deal" button. */
    emptyAction?: ReactNode;
};

/**
 * A complete list page body: saved views, filters, columns, the table and
 * its pages. The page passes the props of the server's list query on.
 */
export function ListView<TRow extends ListRow>({
    url,
    recordsLabel,
    listSchema,
    listState,
    rows,
    views,
    activeView,
    staleFilters,
    canShareViews,
    renderers,
    actions,
    emptyAction,
}: Props<TRow>) {
    const [isSaving, setIsSaving] = useState(false);
    const saveButton = useRef<HTMLButtonElement>(null);
    const viewMenuButton = useRef<HTMLButtonElement>(null);
    const { state, isLoading, change, openView } = useListNavigation({
        url,
        listSchema,
        listState,
        activeView,
    });
    const view = views.find(({ id }) => id === activeView);
    const isViewChanged =
        view !== undefined &&
        !isSameListState(state, stateOfView(view, listSchema), listSchema);
    const visibleColumns = useMemo(
        () =>
            state.columns
                .map((key) =>
                    listSchema.columns.find((column) => column.key === key),
                )
                .filter(
                    (column): column is ListColumnDefinition =>
                        column !== undefined,
                ),
        [state.columns, listSchema.columns],
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:flex-1">
                    <SavedViewPicker
                        views={views}
                        active={view}
                        isChanged={isViewChanged}
                        allLabel={
                            listSchema.defaultFilters.length > 0
                                ? 'Default view'
                                : `All ${recordsLabel}`
                        }
                        menuButton={viewMenuButton}
                        onOpen={openView}
                    />
                    {view &&
                        (view.visibility === 'personal' || canShareViews) && (
                            <SavedViewActions
                                key={view.id}
                                view={view}
                                isChanged={isViewChanged}
                                listSchema={listSchema}
                                state={state}
                                viewMenuButton={viewMenuButton}
                            />
                        )}
                    {listSchema.searchable && (
                        <ListSearch
                            value={state.search}
                            label={`Search ${recordsLabel}`}
                            maxLength={100}
                            onSearch={(search) => change({ search })}
                        />
                    )}
                    <FilterBar
                        filters={listSchema.filters}
                        active={state.filters}
                        onChange={(filters) => change({ filters })}
                    />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <ColumnPicker
                        columns={listSchema.columns}
                        visible={visibleColumns.map(({ key }) => key)}
                        defaults={listSchema.defaultColumns}
                        onChange={(columns) => change({ columns })}
                    />
                    <Button
                        ref={saveButton}
                        variant="outline"
                        size="sm"
                        onClick={() => setIsSaving(true)}
                    >
                        <Bookmark aria-hidden="true" />
                        Save view
                    </Button>
                    {actions}
                </div>
            </div>

            {isSaving && (
                <SaveViewDialog
                    url={url}
                    listSchema={listSchema}
                    state={state}
                    canShare={canShareViews}
                    onClose={() => setIsSaving(false)}
                    onReturnFocus={() => saveButton.current?.focus()}
                />
            )}

            {staleFilters.length > 0 && (
                <p role="status" className="text-sm text-muted-foreground">
                    Some filters or columns no longer exist and were left out:{' '}
                    {staleFilters.join(', ')}.
                </p>
            )}

            <p role="status" className="sr-only">
                {isLoading ? `Loading ${recordsLabel}` : ''}
            </p>

            {rows === undefined && (
                <DataTableSkeleton columns={visibleColumns.length} />
            )}

            {rows && rows.data.length > 0 && (
                <DataTable
                    label={`Table of ${recordsLabel}`}
                    columns={visibleColumns}
                    rows={rows.data}
                    renderers={renderers}
                    sort={state.sort}
                    onSort={(sort) => change({ sort })}
                    isLoading={isLoading}
                />
            )}

            {rows?.data.length === 0 &&
                (state.filters.length > 0 || state.search !== '' ? (
                    <EmptyState
                        title={
                            state.search === ''
                                ? `No ${recordsLabel} match these filters`
                                : `No ${recordsLabel} found for “${state.search}”`
                        }
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => change({ filters: [], search: '' })}
                        >
                            {state.search === ''
                                ? 'Clear the filters'
                                : 'Clear the search and filters'}
                        </Button>
                    </EmptyState>
                ) : (
                    <EmptyState title={`There are no ${recordsLabel} yet`}>
                        {emptyAction}
                    </EmptyState>
                ))}

            {rows && (
                <CursorPagination
                    page={rows}
                    label={`Pages of ${recordsLabel}`}
                    newerLabel="Previous"
                    olderLabel="Next"
                />
            )}
        </div>
    );
}
