import { useRef, useState } from 'react';
import { stop } from '@/actions/App/Modules/Catalogue/Http/Controllers/StockController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { StockDialog } from '@/components/catalogue/stock-dialog';
import { ListCell } from '@/components/data-table/list-cell';
import { Detail, Section } from '@/components/record-details';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { shortDecimal } from '@/lib/money';
import type { CatalogueItemDetails, StockMovement } from '@/types';

const levelLabels = { in_stock: null, low: 'Low', out: 'Out of stock' };

type Props = {
    item: CatalogueItemDetails;
    history: StockMovement[];
    canUpdate: boolean;
};

/** How many are on hand, and what changed that (DES-0027, TASK-0270). */
export function ItemStockSection({ item, history, canUpdate }: Props) {
    const [dialog, setDialog] = useState<'change' | 'stop' | null>(null);
    const changeButton = useRef<HTMLButtonElement>(null);
    const { stock } = item;
    const levelLabel = stock && levelLabels[stock.level];
    const withUnit = (quantity: string) =>
        [shortDecimal(quantity), item.unit].filter(Boolean).join(' ');

    return (
        <Section id="item-stock" title="Stock">
            {stock ? (
                <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    <Detail label="On hand">
                        <span className="mr-2">{withUnit(stock.onHand)}</span>
                        {levelLabel && (
                            <Badge variant="outline">{levelLabel}</Badge>
                        )}
                    </Detail>
                    <Detail label="Counts as low from">
                        {item.stockLowAt
                            ? withUnit(item.stockLowAt)
                            : 'No warning set'}
                    </Detail>
                </dl>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Nobody counts the stock of this product. Once you enter how
                    many there are, quotes show it, and issued invoices take
                    their products off.
                </p>
            )}

            {canUpdate && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        ref={changeButton}
                        variant="outline"
                        size="sm"
                        onClick={() => setDialog('change')}
                    >
                        {stock ? 'Change stock' : 'Count stock'}
                    </Button>
                    {stock && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setDialog('stop')}
                        >
                            Stop counting
                        </Button>
                    )}
                </div>
            )}

            {history.length > 0 && (
                <ol
                    className="divide-y panel"
                    aria-label="Latest changes of the stock"
                >
                    {history.map((movement) => (
                        <li
                            key={movement.id}
                            className="flex items-start justify-between gap-4 px-3 py-2 text-sm"
                        >
                            <div className="min-w-0">
                                <p className="break-words">
                                    <span className="font-medium">
                                        {movement.label}
                                    </span>
                                    {movement.note && ` · ${movement.note}`}
                                </p>
                                <p className="text-muted-foreground">
                                    <ListCell
                                        type="date"
                                        value={movement.createdAt}
                                    />
                                    {movement.createdBy &&
                                        ` by ${movement.createdBy}`}
                                </p>
                            </div>
                            <p className="shrink-0 text-right tabular-nums">
                                <span className="font-medium">
                                    {!movement.quantity.startsWith('-') && '+'}
                                    {shortDecimal(movement.quantity)}
                                </span>
                                <span className="block text-muted-foreground">
                                    {shortDecimal(movement.balance)} on hand
                                </span>
                            </p>
                        </li>
                    ))}
                </ol>
            )}

            {dialog === 'change' && (
                <StockDialog
                    item={item}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => changeButton.current?.focus()}
                />
            )}
            {dialog === 'stop' && (
                <ConfirmActionDialog
                    title={`Stop counting ${item.name}?`}
                    description="The CRM forgets how many are on hand, and quotes no longer show it. The history stays. To start again, count them."
                    submitLabel="Stop counting"
                    action={stop(item.id)}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => changeButton.current?.focus()}
                />
            )}
        </Section>
    );
}
