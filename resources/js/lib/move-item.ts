/** A copy of the list with one item moved to another position. */
export function moveItem<TItem>(
    items: TItem[],
    from: number,
    to: number,
): TItem[] {
    const moved = items.filter((_, index) => index !== from);
    moved.splice(to, 0, items[from]);

    return moved;
}
