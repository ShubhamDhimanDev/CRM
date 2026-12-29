import { Head, Link } from '@inertiajs/react';
import { BadgePercent, Plus, Tags } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    show,
} from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemController';
import exportItems from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemExportController';
import { index as promotions } from '@/actions/App/Modules/Catalogue/Http/Controllers/PromotionController';
import { ItemFormDialog } from '@/components/catalogue/item-form-dialog';
import { PriceChangeDialog } from '@/components/catalogue/price-change-dialog';
import { PriceChangeProgress } from '@/components/catalogue/price-change-progress';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { ImportButton } from '@/components/imports/import-button';
import { Button } from '@/components/ui/button';
import { taxBasis } from '@/lib/catalogue';
import type { CatalogueIndexPageProps, ListRow } from '@/types';

/** The name links to the item page. */
const renderers: CellRenderers<ListRow> = {
    name: (row) => (
        <Link
            href={show(row.id)}
            className="font-medium underline-offset-4 hover:underline"
        >
            <ListCell type="text" value={row.cells.name} />
        </Link>
    ),
};

export default function CatalogueIndex({
    customFieldLayout,
    tax,
    importer,
    priceChange,
    can,
    ...list
}: CatalogueIndexPageProps) {
    const [dialog, setDialog] = useState<'add' | 'prices' | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);
    const pricesButton = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Catalogue" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title="Catalogue"
                        description={`The products and services you sell. ${taxBasis(tax)}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={promotions()}>
                                <BadgePercent aria-hidden="true" />
                                Promotions
                            </Link>
                        </Button>
                        {importer && <ImportButton importer={importer} />}
                        {can.update && (
                            <Button
                                ref={addButton}
                                onClick={() => setDialog('add')}
                            >
                                <Plus aria-hidden="true" />
                                Add item
                            </Button>
                        )}
                    </div>
                </div>

                {priceChange && <PriceChangeProgress change={priceChange} />}

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="items"
                    renderers={renderers}
                    actions={
                        <>
                            {can.update && (
                                <Button
                                    ref={pricesButton}
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setDialog('prices')}
                                >
                                    <Tags aria-hidden="true" />
                                    Change prices
                                </Button>
                            )}
                            {can.export && (
                                <ExportButton url={exportItems.url()} />
                            )}
                        </>
                    }
                    emptyAction={
                        can.update && (
                            <Button size="sm" onClick={() => setDialog('add')}>
                                <Plus aria-hidden="true" />
                                Add item
                            </Button>
                        )
                    }
                />
            </div>

            {dialog === 'add' && (
                <ItemFormDialog
                    customFieldLayout={customFieldLayout}
                    tax={tax}
                    canViewCost={can.viewCost}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}

            {dialog === 'prices' && (
                <PriceChangeDialog
                    listSchema={list.listSchema}
                    listState={list.listState}
                    canViewCost={can.viewCost}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => pricesButton.current?.focus()}
                />
            )}
        </>
    );
}

CatalogueIndex.layout = {
    breadcrumbs: [{ title: 'Catalogue', href: index() }],
};
