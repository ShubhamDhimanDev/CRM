import { useEffect, useRef } from 'react';
import { ListCell } from '@/components/data-table/list-cell';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import type { PriceChangePreview } from '@/types';

type Props = {
    /** The change in words. */
    title: string;
    preview: PriceChangePreview;
    isLocked: boolean;
    onBack: () => void;
};

/**
 * What a bulk price change would do. It takes the focus when it appears, so
 * a screen reader reads it and a second Enter does not confirm it.
 */
export function PriceChangePreviewTable({
    title,
    preview: { count, keptCount, changes },
    isLocked,
    onBack,
}: Props) {
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => heading.current?.focus(), []);

    return (
        <div className="grid min-w-0 gap-4 text-sm">
            <div className="space-y-1">
                <h3
                    ref={heading}
                    tabIndex={-1}
                    className="text-base font-medium outline-none"
                >
                    {title}
                </h3>
                <p>
                    {count === 1
                        ? 'One item is in this change.'
                        : `${count.toLocaleString()} items are in this change.`}
                    {keptCount > 0 &&
                        ` ${keptCount.toLocaleString()} of them ${keptCount === 1 ? 'keeps its price' : 'keep their prices'}, because the new one would be below zero.`}
                </p>
            </div>

            <div
                role="region"
                aria-label="Old and new prices"
                tabIndex={0}
                className="max-h-72 overflow-auto rounded-md border focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <table className="w-full">
                    <thead className="sticky top-0 bg-background">
                        <tr className="border-b text-left">
                            <th scope="col" className="p-2 font-medium">
                                Item
                            </th>
                            <th
                                scope="col"
                                className="p-2 text-right font-medium"
                            >
                                Now
                            </th>
                            <th
                                scope="col"
                                className="p-2 text-right font-medium"
                            >
                                New
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {changes.map(({ id, name, sku, price, newPrice }) => (
                            <tr key={id} className="border-b last:border-b-0">
                                <th
                                    scope="row"
                                    className="p-2 text-left font-normal break-words"
                                >
                                    {name}
                                    {sku && (
                                        <span className="block text-muted-foreground">
                                            {sku}
                                        </span>
                                    )}
                                </th>
                                <td className="p-2 text-right">
                                    <ListCell type="money" value={price} />
                                </td>
                                <td className="p-2 text-right">
                                    {newPrice === null ? (
                                        'Stays the same'
                                    ) : (
                                        <Money amount={newPrice} />
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <p className="text-muted-foreground">
                {count > changes.length &&
                    `These are the first ${changes.length} by name. `}
                There is no button to undo this. Quotes and invoices that
                already have these items stay as they are.
            </p>
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={isLocked}
                    onClick={onBack}
                >
                    Back
                </Button>
            </div>
        </div>
    );
}
