import { useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { column as columnPage } from '@/actions/App/Modules/Pipelines/Http/Controllers/BoardController';
import { firstPageOnly, keepLoadedCards } from '@/lib/board';
import type { BoardCard, BoardCardPage, BoardColumn } from '@/types';

export type UseBoardCardsReturn = {
    cards: BoardCard[];
    /** Names the next page, null at the end; changes after each page. */
    nextCursor: string | null;
    isLoading: boolean;
    hasFailed: boolean;
    loadMore: () => void;
};

/**
 * A column's cards: those the page came with, and the ones loaded since,
 * which stay when the page sends the column again (after a move).
 */
export function useBoardCards(
    pipelineId: number,
    column: BoardColumn,
    isElsewhere: (cardId: number) => boolean,
): UseBoardCardsReturn {
    const [stored, setLoaded] = useState(() => firstPageOnly(column));
    const [failedCursor, setFailedCursor] = useState<string | null>(null);
    const request = useHttp<Record<string, never>, BoardCardPage>({});

    let loaded = stored;

    if (loaded.column !== column) {
        loaded = keepLoadedCards(loaded, column, isElsewhere);
        setLoaded(loaded);
    }

    const { nextCursor } = loaded;

    function loadMore() {
        if (nextCursor === null || request.processing) {
            return;
        }

        setFailedCursor(null);
        request
            .submit(
                columnPage(
                    { pipeline: pipelineId, stage: column.id },
                    { query: { cursor: nextCursor } },
                ),
            )
            .then((page) =>
                setLoaded((current) => {
                    // The column changed meanwhile: this page may not follow it.
                    if (current.nextCursor !== nextCursor) {
                        return current;
                    }

                    const known = new Set(
                        [...current.column.cards, ...current.cards].map(
                            ({ id }) => id,
                        ),
                    );

                    return {
                        column: current.column,
                        cards: [
                            ...current.cards,
                            ...page.cards.filter(({ id }) => !known.has(id)),
                        ],
                        nextCursor: page.nextCursor,
                        isExtended: true,
                    };
                }),
            )
            .catch(() => setFailedCursor(nextCursor));
    }

    return {
        cards: [...column.cards, ...loaded.cards],
        nextCursor,
        isLoading: request.processing,
        hasFailed: nextCursor !== null && failedCursor === nextCursor,
        loadMore,
    };
}
