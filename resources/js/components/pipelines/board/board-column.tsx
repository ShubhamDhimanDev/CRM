import { useDroppable } from '@dnd-kit/core';
import { useRef } from 'react';
import { LoadMore } from '@/components/load-more';
import { Money } from '@/components/money';
import { DealCard } from '@/components/pipelines/board/deal-card';
import { useBoardCards } from '@/hooks/use-board-cards';
import { withMoves } from '@/lib/board';
import type { BoardMove, DropColumn } from '@/lib/board';
import { cn } from '@/lib/utils';
import type { BoardColumn as Column } from '@/types';

type Props = {
    pipelineId: number;
    column: Column;
    /** The board's moves the server has not answered yet. */
    moves: BoardMove[];
    /** Whether another column now has the card. */
    isElsewhere: (cardId: number) => boolean;
    closedDaysShown: number;
    /** What deals are called, in lower case. */
    dealsLabel: string;
};

/** A stage and its deals; more cards load as the user scrolls. */
export function BoardColumn({
    pipelineId,
    column,
    moves,
    isElsewhere,
    closedDaysShown,
    dealsLabel,
}: Props) {
    const {
        cards: knownCards,
        nextCursor,
        isLoading,
        hasFailed,
        loadMore,
    } = useBoardCards(pipelineId, column, isElsewhere);
    const { cards, count, value } = withMoves(column, knownCards, moves);
    const { setNodeRef, isOver } = useDroppable({
        id: `column-${column.id}`,
        data: { column } satisfies DropColumn,
    });
    const list = useRef<HTMLDivElement>(null);
    const headingId = `board-column-${column.id}`;

    return (
        <section
            ref={setNodeRef}
            aria-labelledby={headingId}
            className={cn(
                'flex h-full w-72 max-w-[85vw] shrink-0 flex-col rounded-3xl bg-muted transition-colors',
                isOver && 'bg-accent ring-2 ring-ring ring-inset',
            )}
        >
            <header className="space-y-0.5 px-4 pt-4 pb-2">
                <div className="flex items-baseline justify-between gap-2">
                    <h3
                        id={headingId}
                        className="min-w-0 font-medium break-words"
                    >
                        {column.name}
                    </h3>
                    <span className="shrink-0 text-sm text-muted-foreground tabular-nums">
                        {count}
                        <span className="sr-only"> {dealsLabel}</span>
                    </span>
                </div>
                <p className="text-xs text-muted-foreground">
                    <span className="sr-only">Total value: </span>
                    <Money amount={value} />
                </p>
                {column.type !== 'open' && (
                    <p className="text-xs text-muted-foreground">
                        {closedDaysShown === 1
                            ? 'Closed in the last day'
                            : `Closed in the last ${closedDaysShown} days`}
                    </p>
                )}
            </header>
            <div ref={list} className="min-h-0 flex-1 overflow-y-auto p-2">
                {cards.length === 0 ? (
                    <p className="px-1 py-4 text-center text-sm text-muted-foreground">
                        No {dealsLabel}
                    </p>
                ) : (
                    <ul className="space-y-2">
                        {cards.map((card) => (
                            <li key={card.id}>
                                <DealCard
                                    card={card}
                                    column={column}
                                    isMoving={moves.some(
                                        (move) => move.card.id === card.id,
                                    )}
                                />
                            </li>
                        ))}
                    </ul>
                )}
                {nextCursor !== null && (
                    <LoadMore
                        cursor={nextCursor}
                        isLoading={isLoading}
                        hasFailed={hasFailed}
                        label="Show more"
                        failedMessage={`More ${dealsLabel} could not be loaded.`}
                        scroller={list}
                        onLoad={loadMore}
                    />
                )}
            </div>
        </section>
    );
}
