import type { KeyboardCoordinateGetter } from '@dnd-kit/core';

/**
 * Moves a card picked up with the keyboard one column at a time: the left
 * and right arrow keys go to the next column's centre.
 */
export const columnCoordinates: KeyboardCoordinateGetter = (
    event,
    { currentCoordinates, context },
) => {
    const step =
        event.code === 'ArrowRight' ? 1 : event.code === 'ArrowLeft' ? -1 : 0;

    if (step === 0) {
        return undefined;
    }

    event.preventDefault();

    const columns = context.droppableContainers
        .getEnabled()
        .flatMap(({ id }) => {
            const rect = context.droppableRects.get(id);

            return rect ? [{ id, rect }] : [];
        })
        .sort((a, b) => a.rect.left - b.rect.left);
    const current = columns.findIndex(({ id }) => id === context.over?.id);
    const next = columns[current + step];

    if (current === -1 || !next) {
        return undefined;
    }

    const cardWidth = context.collisionRect?.width ?? next.rect.width;

    return {
        x: next.rect.left + (next.rect.width - cardWidth) / 2,
        y: currentCoordinates.y,
    };
};
