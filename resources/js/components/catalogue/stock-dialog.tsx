import { useForm } from '@inertiajs/react';
import { store } from '@/actions/App/Modules/Catalogue/Http/Controllers/StockController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import { shortDecimal } from '@/lib/money';
import type { CatalogueItemDetails } from '@/types';

const kinds = [
    { value: 'received', label: 'Add what came in', quantity: 'Received' },
    { value: 'removed', label: 'Take some out', quantity: 'Taken out' },
    { value: 'count', label: 'Enter a new count', quantity: 'On hand now' },
];

type Props = {
    item: CatalogueItemDetails;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Changes how many of a product are on hand; the first time it is a count. */
export function StockDialog({ item, onClose, onReturnFocus }: Props) {
    const isCounted = item.stock !== null;
    const form = useForm({
        kind: isCounted ? 'received' : 'count',
        quantity: '',
        note: '',
        low_at: item.stockLowAt ? shortDecimal(item.stockLowAt) : '',
    });
    const { data, setData, errors } = form;

    return (
        <FormDialog
            title={isCounted ? 'Change stock' : 'Count stock'}
            description={
                item.stock
                    ? `${item.name}: ${shortDecimal(item.stock.onHand)} on hand.`
                    : `How many of ${item.name} are there now?`
            }
            submitLabel="Save"
            isProcessing={form.processing}
            error={fieldError(errors, 'stock')}
            onSubmit={() =>
                form.submit(store(item.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {isCounted && (
                    <SelectField
                        id="stock-kind"
                        label="What happened"
                        options={kinds}
                        value={data.kind}
                        onChange={(kind) => setData('kind', kind ?? 'count')}
                        error={errors.kind}
                    />
                )}
                <FormField
                    id="stock-quantity"
                    label={
                        kinds.find(({ value }) => value === data.kind)
                            ?.quantity ?? 'Quantity'
                    }
                    error={errors.quantity}
                >
                    <Input
                        {...controlProps('stock-quantity', errors.quantity)}
                        inputMode="decimal"
                        maxLength={16}
                        required
                        value={data.quantity}
                        onChange={(event) =>
                            setData('quantity', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="stock-low-at"
                    label="Counts as low from"
                    description="Leave it empty for no warning."
                    error={errors.low_at}
                >
                    <Input
                        {...controlProps('stock-low-at', errors.low_at)}
                        inputMode="decimal"
                        maxLength={16}
                        value={data.low_at}
                        onChange={(event) =>
                            setData('low_at', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="stock-note"
                    label="Note"
                    description="Optional, such as the delivery number."
                    error={errors.note}
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('stock-note', errors.note)}
                        maxLength={255}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                    />
                </FormField>
            </div>
        </FormDialog>
    );
}
