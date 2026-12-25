import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { stage as moveToStage } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealMoveController';
import type { BoardMove } from '@/lib/board';
import { missingFields } from '@/lib/required-fields';
import type { BoardCard, BoardColumn } from '@/types';

/** What a move brings up to date. */
export const BOARD_PROPS = ['columns', 'customFieldLayout'];

/** A move the server refused until these fields are filled. */
export type IncompleteMove = {
    card: BoardCard;
    to: BoardColumn;
    /** `value` and `custom_fields.<key>`, as the server names them. */
    fields: string[];
};

export type UseBoardMovesReturn = {
    /** Shown on the board before the server answers. */
    moves: BoardMove[];
    move: (card: BoardCard, from: BoardColumn, to: BoardColumn) => void;
    /** The move whose missing fields to ask for now. */
    incomplete: IncompleteMove | null;
    closeIncomplete: () => void;
};

/**
 * Moves cards between columns. A move shows at once; when the server
 * refuses it, taking it off the list puts the card back. Moves run side by
 * side, so a quick second one does not cancel the first.
 */
export function useBoardMoves(
    onSettled: (cardId: number) => void,
): UseBoardMovesReturn {
    const [moves, setMoves] = useState<BoardMove[]>([]);
    const [incomplete, setIncomplete] = useState<IncompleteMove[]>([]);

    function move(card: BoardCard, from: BoardColumn, to: BoardColumn) {
        const failed = () => {
            toast.error(
                `${card.title} could not be moved. Reload the page and try again.`,
            );

            return false;
        };

        setMoves((current) => [
            ...current,
            { card, fromId: from.id, toId: to.id },
        ]);
        router.visit(moveToStage(card.id), {
            data: { stage_id: to.id },
            async: true,
            only: BOARD_PROPS,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                const fields = missingFields(errors);

                if (fields.length > 0) {
                    setIncomplete((current) => [
                        ...current,
                        { card, to, fields },
                    ]);
                } else {
                    toast.error(
                        Object.values(errors)[0] ??
                            `${card.title} could not be moved.`,
                    );
                }
            },
            onHttpException: failed,
            onNetworkError: failed,
            onFinish: () => {
                setMoves((current) =>
                    current.filter((open) => open.card.id !== card.id),
                );
                onSettled(card.id);
            },
        });
    }

    return {
        moves,
        move,
        incomplete: incomplete[0] ?? null,
        closeIncomplete: () => setIncomplete((current) => current.slice(1)),
    };
}
