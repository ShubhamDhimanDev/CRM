import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import InputError from '@/components/input-error';
import { MoneyField } from '@/components/money-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    defaultRateName,
    itemTypes,
    taxBasis,
    taxRateName,
} from '@/lib/catalogue';
import { controlProps } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';
import type {
    CatalogueItemDetails,
    CatalogueTax,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    /** The item to change; leave out to add one. */
    item?: CatalogueItemDetails;
    customFieldLayout: CustomFieldLayoutItem[];
    tax: CatalogueTax;
    /** Without it the cost price is not shown and not sent. */
    canViewCost: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds a product or service, or changes one. */
export function ItemFormDialog({
    item,
    customFieldLayout,
    tax,
    canViewCost,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        type: item?.type ?? 'product',
        name: item?.name ?? '',
        sku: item?.sku ?? '',
        unit: item?.unit ?? '',
        description: item?.description ?? '',
        sell_price: editableAmount(item?.sellPrice ?? null),
        cost_price: editableAmount(item?.costPrice ?? null),
        tax_rate_key: item?.taxRateKey ?? null,
        is_active: item?.isActive ?? true,
        custom_fields: (item?.customFields ?? {}) as CustomFieldFormValues,
    });
    const { data, setData, errors } = form;

    function submit() {
        form.transform(({ cost_price, ...values }) =>
            canViewCost ? { ...values, cost_price } : values,
        );
        form.submit(item ? update(item.id) : store(), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title={item ? `Edit ${item.name}` : 'Add an item'}
            description={
                item
                    ? 'Quotes and invoices that already have this item stay as they are.'
                    : 'A product or service to put on quotes and invoices.'
            }
            submitLabel={item ? 'Save' : 'Add item'}
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="item-name"
                    label="Name"
                    error={errors.name}
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('item-name', errors.name)}
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                        maxLength={255}
                        required
                    />
                </FormField>
                <SelectField
                    id="item-type"
                    label="Type"
                    options={itemTypes}
                    value={data.type}
                    onChange={(type) =>
                        setData(
                            'type',
                            type === 'service' ? 'service' : 'product',
                        )
                    }
                    error={errors.type}
                />
                <FormField
                    id="item-sku"
                    label="SKU"
                    description="Your own code for it. No two items can have the same one."
                    error={errors.sku}
                >
                    <Input
                        {...controlProps('item-sku', errors.sku)}
                        value={data.sku}
                        onChange={(event) => setData('sku', event.target.value)}
                        maxLength={64}
                    />
                </FormField>
                <FormField
                    id="item-description"
                    label="Description"
                    description="A new quote or invoice line starts with this text. Leave it empty to use the name."
                    error={errors.description}
                    className="sm:col-span-2"
                >
                    <Textarea
                        {...controlProps(
                            'item-description',
                            errors.description,
                        )}
                        className="max-h-48"
                        value={data.description}
                        onChange={(event) =>
                            setData('description', event.target.value)
                        }
                        maxLength={5000}
                    />
                </FormField>
                <MoneyField
                    id="item-sell-price"
                    label="Sell price"
                    description={taxBasis(tax)}
                    value={data.sell_price}
                    error={errors.sell_price}
                    required
                    onChange={(value) => setData('sell_price', value)}
                />
                {canViewCost && (
                    <MoneyField
                        id="item-cost-price"
                        label="Cost price"
                        description="What it costs you. Customers never see it."
                        value={data.cost_price}
                        error={errors.cost_price}
                        onChange={(value) => setData('cost_price', value)}
                    />
                )}
                <SelectField
                    id="item-tax-rate"
                    label="Tax rate"
                    options={tax.rates.map((rate) => ({
                        value: rate.key,
                        label: taxRateName(rate),
                    }))}
                    emptyLabel={defaultRateName(tax)}
                    value={data.tax_rate_key}
                    onChange={(key) => setData('tax_rate_key', key)}
                    error={errors.tax_rate_key}
                />
                <FormField
                    id="item-unit"
                    label="Unit"
                    description="Such as each, hour or box."
                    error={errors.unit}
                >
                    <Input
                        {...controlProps('item-unit', errors.unit)}
                        value={data.unit}
                        onChange={(event) =>
                            setData('unit', event.target.value)
                        }
                        maxLength={20}
                    />
                </FormField>
            </div>

            <CustomFieldInputs
                fields={customFieldLayout}
                values={data.custom_fields}
                errors={errors}
                onChange={(values) => setData('custom_fields', values)}
            />

            <div className="grid gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={data.is_active}
                        onCheckedChange={(checked) =>
                            setData('is_active', checked === true)
                        }
                    />
                    Offer it on new quotes and invoices
                </label>
                <InputError message={errors.is_active} />
            </div>
        </FormDialog>
    );
}
