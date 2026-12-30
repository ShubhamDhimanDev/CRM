import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemController';
import { Money } from '@/components/money';
import { Badge } from '@/components/ui/badge';
import { stockText } from '@/lib/catalogue';
import type { ItemStock } from '@/types';

export type DealProductsPanelProps = {
    products: {
        id: number;
        name: string;
        /** False for one the website named that is not in the catalogue. */
        isKnown: boolean;
        /** Null when the user may not see the catalogue. */
        item: {
            id: number;
            sku: string | null;
            /** As the server sent it ("1234.5000"). */
            sellPrice: string;
            stock: ItemStock | null;
            /** Whether a new quote can still use it. */
            isOffered: boolean;
        } | null;
    }[];
};

/** The products a customer asked about on the website (Leads). */
export function DealProductsPanel({ products }: DealProductsPanelProps) {
    return (
        <ul className="divide-y text-sm">
            {products.map(({ id, name, isKnown, item }) => (
                <li
                    key={id}
                    className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2"
                >
                    <div className="min-w-0">
                        {item ? (
                            <Link
                                href={show(item.id)}
                                className="font-medium break-words underline-offset-4 hover:underline"
                            >
                                {name}
                            </Link>
                        ) : (
                            <span className="font-medium break-words">
                                {name}
                            </span>
                        )}
                        {item && (
                            <p className="text-muted-foreground">
                                {[item.sku, item.stock && stockText(item.stock)]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        {!isKnown && (
                            <Badge variant="outline">
                                Not in the catalogue
                            </Badge>
                        )}
                        {item && !item.isOffered && (
                            <Badge variant="outline">No longer offered</Badge>
                        )}
                        {item && <Money amount={item.sellPrice} />}
                    </div>
                </li>
            ))}
        </ul>
    );
}
