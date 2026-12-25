import type { BoardCard, BoardCardPage, BoardColumn } from '@/types';

/** What a card carries while it is dragged. */
export type DraggedCard = { card: BoardCard; column: BoardColumn };

/** What a column tells about itself as a drop target. */
export type DropColumn = { column: BoardColumn };

/** The element id of a card's move button. */
export function moveHandleId(cardId: number): string {
    return `board-card-${cardId}-move`;
}

/** The element id of a card's link to its deal. */
export function cardLinkId(cardId: number): string {
    return `board-card-${cardId}`;
}

/** A move the server has not answered yet. */
export type BoardMove = {
    card: BoardCard;
    fromId: number;
    toId: number;
};

/** The cards of a column loaded after its first page. */
export type LoadedCards = BoardCardPage & {
    /** The column as the page last sent it. */
    column: BoardColumn;
    /** Whether any page after the first was loaded. */
    isExtended: boolean;
};

export function firstPageOnly(column: BoardColumn): LoadedCards {
    return {
        column,
        cards: [],
        nextCursor: column.nextCursor,
        isExtended: false,
    };
}

/** Whether a card comes after another on the board: latest arrivals first. */
function comesAfter(card: BoardCard, other: BoardCard): boolean {
    return card.stageEnteredAt === other.stageEnteredAt
        ? card.id < other.id
        : card.stageEnteredAt < other.stageEnteredAt;
}

/**
 * The loaded cards after the page sent the column again: its first page
 * replaces the cards it covers, the cards after it stay, and a card now in
 * another column goes.
 */
export function keepLoadedCards(
    loaded: LoadedCards,
    column: BoardColumn,
    isElsewhere: (cardId: number) => boolean,
): LoadedCards {
    const last = column.cards.at(-1);

    if (!loaded.isExtended || column.nextCursor === null || !last) {
        return firstPageOnly(column);
    }

    return {
        ...loaded,
        column,
        cards: [...loaded.column.cards, ...loaded.cards].filter(
            (card) => comesAfter(card, last) && !isElsewhere(card.id),
        ),
    };
}

/**
 * A column's cards, count and value as they will be once the open moves
 * succeed. A move the page already shows changes nothing.
 */
export function withMoves(
    column: BoardColumn,
    cards: BoardCard[],
    moves: BoardMove[],
): { cards: BoardCard[]; count: number; value: string } {
    let shown = cards;
    let count = column.count;
    let value = Number(column.value);

    for (const { card, fromId, toId } of moves) {
        const isShown = shown.some(({ id }) => id === card.id);

        if (fromId === column.id && isShown) {
            shown = shown.filter(({ id }) => id !== card.id);
            count -= 1;
            value -= Number(card.value ?? 0);
        } else if (toId === column.id && !isShown) {
            shown = [card, ...shown];
            count += 1;
            value += Number(card.value ?? 0);
        }
    }

    return { cards: shown, count, value: String(value) };
}
