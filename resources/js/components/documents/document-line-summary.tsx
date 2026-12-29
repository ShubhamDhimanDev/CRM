import { StockNote } from '@/components/catalogue/stock-note';
import { Money } from '@/components/money';
import { shortDecimal } from '@/lib/money';
import type { DocumentLine } from '@/types';

type Props = {
    lines: DocumentLine[];
    currency: string;
    /** What the tax is called, such as "GST". */
    taxLabel: string;
};

/** The lines of a quote or invoice for reading. */
export function DocumentLineSummary({ lines, currency, taxLabel }: Props) {
    if (lines.length === 0) {
        return (
            <p className="panel-empty p-6 text-center text-sm text-muted-foreground">
                There are no lines yet.
            </p>
        );
    }

    const quantities = new Map<number | null, number>();

    for (const { catalogueItemId: item, quantity } of lines) {
        quantities.set(item, (quantities.get(item) ?? 0) + Number(quantity));
    }

    return (
        <ol className="divide-y panel">
            {lines.map((line) => (
                <li
                    key={line.id}
                    className="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 p-3 text-sm sm:flex-nowrap"
                >
                    <div className="min-w-0 basis-full space-y-1 sm:basis-auto">
                        <p className="font-medium break-words whitespace-pre-line">
                            {line.description}
                        </p>
                        <p className="text-muted-foreground">
                            {shortDecimal(line.quantity)}
                            {line.unit && ` ${line.unit}`} ×{' '}
                            <Money
                                amount={line.unitPrice}
                                currency={currency}
                            />
                            {` · ${line.taxName} (${shortDecimal(line.taxPercent)}%)`}
                            {line.sku && ` · ${line.sku}`}
                        </p>
                        {Number(line.discount) !== 0 && (
                            <p className="text-muted-foreground">
                                {line.promotion ?? 'Discount'}{' '}
                                <Money
                                    amount={`-${line.discount}`}
                                    currency={currency}
                                />
                                {line.discountType === 'percent' &&
                                    line.discountValue &&
                                    ` (${shortDecimal(line.discountValue)}%)`}
                            </p>
                        )}
                        {line.stock && (
                            <StockNote
                                stock={line.stock}
                                wanted={
                                    quantities.get(line.catalogueItemId) ?? 0
                                }
                            />
                        )}
                        {line.costPrice && (
                            <p className="text-muted-foreground">
                                Cost price{' '}
                                <Money
                                    amount={line.costPrice}
                                    currency={currency}
                                />
                            </p>
                        )}
                    </div>
                    <p className="ml-auto shrink-0 text-right">
                        <span className="text-muted-foreground">
                            Total with {taxLabel}{' '}
                        </span>
                        <span className="font-medium">
                            <Money amount={line.total} currency={currency} />
                        </span>
                    </p>
                </li>
            ))}
        </ol>
    );
}
