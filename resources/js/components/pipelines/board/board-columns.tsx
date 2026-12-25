import {
    closestCenter,
    DndContext,
    DragOverlay,
    KeyboardSensor,
    MouseSensor,
    pointerWithin,
    TouchSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type {
    Active,
    Announcements,
    CollisionDetection,
    DragEndEvent,
    Over,
} from '@dnd-kit/core';
import { useState } from 'react';
import { BoardColumn } from '@/components/pipelines/board/board-column';
import { DealCardPreview } from '@/components/pipelines/board/deal-card';
import { MissingFieldsDialog } from '@/components/pipelines/board/missing-fields-dialog';
import { LostDealDialog } from '@/components/pipelines/deals/lost-deal-dialog';
import { WonDealDialog } from '@/components/pipelines/deals/won-deal-dialog';
import { BOARD_PROPS, useBoardMoves } from '@/hooks/use-board-moves';
import { cardLinkId, moveHandleId } from '@/lib/board';
import type { DraggedCard, DropColumn } from '@/lib/board';
import { columnCoordinates } from '@/lib/board-keyboard';
import type {
    BoardCard,
    BoardColumn as Column,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    pipelineId: number;
    columns: Column[];
    closedDaysShown: number;
    customFieldLayout: CustomFieldLayoutItem[];
    /** What deals are called, in lower case. */
    dealsLabel: string;
};

const draggedFrom = (active: Active) =>
    active.data.current as DraggedCard | undefined;

const droppedOn = (over: Over | null) =>
    (over?.data.current as DropColumn | undefined)?.column;

/** The column under the pointer, or for the keyboard the nearest one. */
const findColumn: CollisionDetection = (args) =>
    args.pointerCoordinates ? pointerWithin(args) : closestCenter(args);

const announcements: Announcements = {
    onDragStart: ({ active }) =>
        `Picked up ${draggedFrom(active)?.card.title}.`,
    onDragOver: ({ active, over }) =>
        over
            ? `${draggedFrom(active)?.card.title} is over ${droppedOn(over)?.name}.`
            : `${draggedFrom(active)?.card.title} is not over a column.`,
    onDragEnd: ({ active, over }) =>
        over
            ? `Dropped ${draggedFrom(active)?.card.title} on ${droppedOn(over)?.name}.`
            : `${draggedFrom(active)?.card.title} was not moved.`,
    onDragCancel: ({ active }) =>
        `${draggedFrom(active)?.card.title} was not moved.`,
};

/**
 * A moved card is a new element in its new column, so it loses the focus. A
 * closed deal's card has no move button; its link takes the focus.
 */
function restoreFocus(cardId: number) {
    requestAnimationFrame(() => {
        if (document.activeElement === document.body) {
            (
                document.getElementById(moveHandleId(cardId)) ??
                document.getElementById(cardLinkId(cardId))
            )?.focus();
        }
    });
}

/**
 * The board's columns. Cards move by mouse, by touch (press and hold), or
 * with the keyboard from their move button: Space, the left and right arrow
 * keys, Space. Dropping a card on the won or lost column asks for the rest
 * first; the card stays where it is until that is saved.
 */
export function BoardColumns({
    pipelineId,
    columns,
    closedDaysShown,
    customFieldLayout,
    dealsLabel,
}: Props) {
    const [dragged, setDragged] = useState<DraggedCard | null>(null);
    const [closing, setClosing] = useState<{
        card: BoardCard;
        as: 'won' | 'lost';
    } | null>(null);
    const { moves, move, incomplete, closeIncomplete } =
        useBoardMoves(restoreFocus);
    const sensors = useSensors(
        // A click still opens the deal, and a swipe still scrolls.
        useSensor(MouseSensor, { activationConstraint: { distance: 8 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 200, tolerance: 8 },
        }),
        useSensor(KeyboardSensor, { coordinateGetter: columnCoordinates }),
    );
    const columnOfCard = new Map(
        columns.flatMap(({ id, cards }) => cards.map((card) => [card.id, id])),
    );

    function dragEnd({ active, over }: DragEndEvent) {
        const from = draggedFrom(active);
        const to = droppedOn(over);

        setDragged(null);

        if (!from || !to || from.column.id === to.id) {
            return;
        }

        if (to.type !== 'open') {
            setClosing({ card: from.card, as: to.type });

            return;
        }

        move(from.card, from.column, to);
        restoreFocus(from.card.id);
    }

    const CloseDialog =
        closing && (closing.as === 'won' ? WonDealDialog : LostDealDialog);

    return (
        <>
            <DndContext
                sensors={sensors}
                collisionDetection={findColumn}
                accessibility={{
                    announcements,
                    restoreFocus: false,
                    screenReaderInstructions: {
                        draggable:
                            'To move this card, press Space. Use the left and right arrow keys to choose a column, then press Space to drop it or Escape to cancel.',
                    },
                }}
                onDragStart={({ active }) =>
                    setDragged(draggedFrom(active) ?? null)
                }
                onDragEnd={dragEnd}
                onDragCancel={() => setDragged(null)}
            >
                <div className="flex h-[calc(100svh-12rem)] min-h-96 gap-3 overflow-x-auto pb-2">
                    {columns.map((column) => (
                        <BoardColumn
                            key={column.id}
                            pipelineId={pipelineId}
                            column={column}
                            moves={moves}
                            isElsewhere={(cardId) =>
                                (columnOfCard.get(cardId) ?? column.id) !==
                                column.id
                            }
                            closedDaysShown={closedDaysShown}
                            dealsLabel={dealsLabel}
                        />
                    ))}
                </div>
                <DragOverlay dropAnimation={null}>
                    {dragged && <DealCardPreview card={dragged.card} />}
                </DragOverlay>
            </DndContext>

            {CloseDialog && closing && (
                <CloseDialog
                    key={closing.card.id}
                    deal={closing.card}
                    customFieldLayout={customFieldLayout}
                    only={BOARD_PROPS}
                    onClose={() => setClosing(null)}
                    onReturnFocus={() => restoreFocus(closing.card.id)}
                />
            )}

            {incomplete && (
                <MissingFieldsDialog
                    key={`${incomplete.card.id}-${incomplete.to.id}`}
                    move={incomplete}
                    customFieldLayout={customFieldLayout}
                    onClose={closeIncomplete}
                    onReturnFocus={() =>
                        document
                            .getElementById(moveHandleId(incomplete.card.id))
                            ?.focus()
                    }
                />
            )}
        </>
    );
}
