import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { defaultListState, listQuery, stateOfView } from '@/lib/list-state';
import type { ListQuery } from '@/lib/list-state';
import type { ListPageProps, ListState, SavedView } from '@/types';

type Options = Pick<
    ListPageProps,
    'listSchema' | 'listState' | 'activeView'
> & {
    /** The list's address without a query string. */
    url: string;
};

export type UseListNavigationReturn = {
    /** What the list shows, changes that are still loading included. */
    state: ListState;
    isLoading: boolean;
    change: (changes: Partial<ListState>) => void;
    /** Shows a saved view, or the plain list for null. */
    openView: (view: SavedView | null) => void;
};

/**
 * Keeps filters, sorting and columns of a list in the page address. A change
 * is a visit back to the first page; the server answers with the new rows.
 */
export function useListNavigation({
    url,
    listSchema,
    listState,
    activeView,
}: Options): UseListNavigationReturn {
    const [pending, setPending] = useState<ListState | null>(null);
    const latestVisit = useRef(0);
    const state = pending ?? listState;

    /**
     * The new state counts at once, so a second change made before the
     * answer builds on it. That second visit cancels the first one, whose
     * end must then not clear the newer state.
     */
    function visit(next: ListState, query: ListQuery) {
        const visitNumber = ++latestVisit.current;

        setPending(next);
        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            queryStringArrayFormat: 'indices',
            onFinish: () => {
                if (latestVisit.current === visitNumber) {
                    setPending(null);
                }
            },
        });
    }

    return {
        state,
        isLoading: pending !== null,
        change: (changes) => {
            const next = { ...state, ...changes };

            visit(next, listQuery(next, listSchema, activeView));
        },
        openView: (view) =>
            view
                ? visit(stateOfView(view, listSchema), { view: view.id })
                : visit(defaultListState(listSchema), {}),
    };
}
