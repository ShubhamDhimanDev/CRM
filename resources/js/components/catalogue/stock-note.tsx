import { TriangleAlert } from 'lucide-react';
import { stockText } from '@/lib/catalogue';
import type { ItemStock } from '@/types';

/** How many are on hand, with a warning when a document needs more. */
export function StockNote({
    stock,
    wanted,
}: {
    stock: ItemStock;
    /** How many the whole document has of the item. */
    wanted: number;
}) {
    if (wanted <= Number(stock.onHand)) {
        return (
            <p className="text-sm text-muted-foreground">{stockText(stock)}</p>
        );
    }

    return (
        <p className="flex items-start gap-1.5 text-sm text-amber-800 dark:text-amber-300">
            <TriangleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>Not enough: {stockText(stock)}</span>
        </p>
    );
}
