import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    archive,
    index,
    show,
    unarchive,
} from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { ItemFormDialog } from '@/components/catalogue/item-form-dialog';
import { ItemStockSection } from '@/components/catalogue/item-stock-section';
import { CustomFieldValues } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import { Money } from '@/components/money';
import { Detail, Section } from '@/components/record-details';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    defaultRateName,
    itemTypes,
    taxBasis,
    taxRateName,
} from '@/lib/catalogue';
import type { CatalogueShowPageProps } from '@/types';

const statusLabels = {
    active: 'Active',
    off: 'Switched off',
    archived: 'Archived',
};

export default function CatalogueShow({
    item,
    stockHistory,
    customFieldLayout,
    tax,
    can,
}: CatalogueShowPageProps) {
    const [dialog, setDialog] = useState<'edit' | 'archive' | null>(null);
    const editButton = useRef<HTMLButtonElement>(null);
    /** Archive or Restore, whichever the item can have. */
    const archiveButton = useRef<HTMLButtonElement>(null);
    const restoring = useForm({});
    const isArchived = item.status === 'archived';
    const rate = tax.rates.find(({ key }) => key === item.taxRateKey);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Catalogue', href: index() },
            { title: item.name, href: show(item.id) },
        ],
    });

    function restore() {
        restoring.submit(unarchive(item.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={item.name} />
            <div className="w-full max-w-5xl space-y-8 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title={item.name}
                        description={item.sku ? `SKU: ${item.sku}` : 'No SKU'}
                    />
                    {can.update && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                ref={editButton}
                                variant="outline"
                                size="sm"
                                onClick={() => setDialog('edit')}
                            >
                                <Pencil aria-hidden="true" />
                                Edit
                            </Button>
                            <Button
                                ref={archiveButton}
                                variant="outline"
                                size="sm"
                                disabled={restoring.processing}
                                onClick={
                                    isArchived
                                        ? restore
                                        : () => setDialog('archive')
                                }
                            >
                                {isArchived ? (
                                    <ArchiveRestore aria-hidden="true" />
                                ) : (
                                    <Archive aria-hidden="true" />
                                )}
                                {isArchived ? 'Restore' : 'Archive'}
                            </Button>
                        </div>
                    )}
                </div>

                <Section id="item-prices" title="Prices">
                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <Detail label="Sell price">
                            <Money amount={item.sellPrice} />
                        </Detail>
                        {item.costPrice !== undefined && (
                            <Detail label="Cost price">
                                <ListCell type="money" value={item.costPrice} />
                            </Detail>
                        )}
                        <Detail label="Tax rate">
                            {rate ? taxRateName(rate) : defaultRateName(tax)}
                        </Detail>
                        <Detail label="Unit">
                            <ListCell type="text" value={item.unit} />
                        </Detail>
                    </dl>
                    <p className="text-sm text-muted-foreground">
                        {taxBasis(tax)}
                    </p>
                </Section>

                {(item.type === 'product' || item.stock) && (
                    <ItemStockSection
                        item={item}
                        history={stockHistory}
                        canUpdate={can.updateStock}
                    />
                )}

                <Section id="item-details" title="Details">
                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        <Detail label="Status">
                            <Badge
                                variant={
                                    item.status === 'active'
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {statusLabels[item.status]}
                            </Badge>
                            {item.status !== 'active' && (
                                <span className="mt-1 block text-muted-foreground">
                                    Not offered on new quotes and invoices.
                                </span>
                            )}
                        </Detail>
                        <Detail label="Type">
                            {
                                itemTypes.find(
                                    ({ value }) => value === item.type,
                                )?.label
                            }
                        </Detail>
                        <Detail label="Description">
                            <span className="whitespace-pre-line">
                                <ListCell
                                    type="text"
                                    value={item.description}
                                />
                            </span>
                        </Detail>
                        <Detail label="Added">
                            <ListCell type="date" value={item.createdAt} />
                        </Detail>
                        <Detail label="Last changed">
                            <ListCell type="date" value={item.updatedAt} />
                            {item.updatedBy && ` by ${item.updatedBy}`}
                        </Detail>
                    </dl>
                </Section>

                {customFieldLayout.length > 0 && (
                    <CustomFieldValues
                        fields={customFieldLayout}
                        values={item.customFields}
                    />
                )}
            </div>

            {dialog === 'edit' && (
                <ItemFormDialog
                    item={item}
                    customFieldLayout={customFieldLayout}
                    tax={tax}
                    canViewCost={can.viewCost}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}

            {dialog === 'archive' && (
                <ConfirmActionDialog
                    title={`Archive ${item.name}?`}
                    description="It is no longer offered on new quotes and invoices, and the list leaves it out. Quotes and invoices that already have it stay as they are. You can restore it later."
                    submitLabel="Archive item"
                    action={archive(item.id)}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => archiveButton.current?.focus()}
                />
            )}
        </>
    );
}
