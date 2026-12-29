import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Modules/Catalogue/Http/Controllers/PromotionController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { CatalogueItemSearch } from '@/components/documents/catalogue-item-search';
import InputError from '@/components/input-error';
import { MoneyField } from '@/components/money-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { taxBasis } from '@/lib/catalogue';
import { controlProps, fieldError } from '@/lib/form-errors';
import { editableAmount, shortDecimal } from '@/lib/money';
import type {
    CatalogueTax,
    Promotion,
    PromotionChoices,
    PromotionItem,
    PromotionKind,
    PromotionScope,
} from '@/types';

type Props = {
    /** The promotion to change; null adds one. */
    promotion: Promotion | null;
    choices: PromotionChoices;
    tax: CatalogueTax;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds a promotion or changes one (DES-0027, TASK-0271). */
export function PromotionDialog({
    promotion,
    choices,
    tax,
    onClose,
    onReturnFocus,
}: Props) {
    const [items, setItems] = useState<PromotionItem[]>(promotion?.items ?? []);
    const form = useForm({
        name: promotion?.name ?? '',
        kind: promotion?.kind ?? ('buy_pay' as PromotionKind),
        buy_quantity: String(promotion?.buyQuantity ?? ''),
        pay_quantity: String(promotion?.payQuantity ?? ''),
        amount_off: editableAmount(promotion?.amountOff ?? null),
        percent: promotion?.percent ? shortDecimal(promotion.percent) : '',
        scope: promotion?.scope ?? ('products' as PromotionScope),
        starts_on: promotion?.startsOn ?? choices.today,
        ends_on: promotion?.endsOn ?? '',
        is_active: promotion?.isActive ?? true,
    });
    const { data, setData, errors } = form;
    const itemsError = fieldError(errors, 'item_ids');

    const text = (
        name:
            | 'name'
            | 'buy_quantity'
            | 'pay_quantity'
            | 'percent'
            | 'starts_on'
            | 'ends_on',
    ) => ({
        ...controlProps(`promotion-${name}`, errors[name]),
        value: data[name],
        onChange: (event: { target: { value: string } }) =>
            setData(name, event.target.value),
    });

    function submit() {
        form.transform((values) => ({
            ...values,
            item_ids: values.scope === 'items' ? items.map(({ id }) => id) : [],
        }));
        form.submit(promotion ? update(promotion.id) : store(), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title={promotion ? `Edit ${promotion.name}` : 'Add a promotion'}
            description={
                promotion
                    ? 'Quotes that were already sent keep their price.'
                    : 'From its first day, quotes get it by themselves when they are saved.'
            }
            submitLabel={promotion ? 'Save' : 'Add promotion'}
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="promotion-name"
                    label="Name"
                    description="Customers see it next to the discount."
                    error={errors.name}
                    className="sm:col-span-2"
                >
                    <Input {...text('name')} maxLength={100} required />
                </FormField>
                <SelectField
                    id="promotion-kind"
                    label="What it gives"
                    options={choices.kinds}
                    value={data.kind}
                    onChange={(kind) =>
                        setData('kind', (kind ?? 'buy_pay') as PromotionKind)
                    }
                    error={errors.kind}
                />
                {data.kind === 'buy_pay' && (
                    <div className="grid grid-cols-2 items-start gap-4">
                        <FormField
                            id="promotion-buy_quantity"
                            label="Buy"
                            error={errors.buy_quantity}
                        >
                            <Input
                                {...text('buy_quantity')}
                                inputMode="numeric"
                                maxLength={4}
                                required
                            />
                        </FormField>
                        <FormField
                            id="promotion-pay_quantity"
                            label="Pay for"
                            error={errors.pay_quantity}
                        >
                            <Input
                                {...text('pay_quantity')}
                                inputMode="numeric"
                                maxLength={4}
                                required
                            />
                        </FormField>
                    </div>
                )}
                {data.kind === 'amount_off' && (
                    <MoneyField
                        id="promotion-amount_off"
                        label="Amount off each"
                        description={taxBasis(tax)}
                        value={data.amount_off}
                        error={errors.amount_off}
                        required
                        onChange={(value) => setData('amount_off', value)}
                    />
                )}
                {data.kind === 'first_order' && (
                    <FormField
                        id="promotion-percent"
                        label="Percentage off"
                        description="Off the whole quote, for a customer without a won deal or an accepted quote."
                        error={errors.percent}
                    >
                        <Input
                            {...text('percent')}
                            inputMode="decimal"
                            maxLength={8}
                            required
                        />
                    </FormField>
                )}
                {data.kind !== 'first_order' && (
                    <SelectField
                        id="promotion-scope"
                        label="For"
                        options={choices.scopes}
                        value={data.scope}
                        onChange={(scope) =>
                            setData('scope', (scope ?? 'all') as PromotionScope)
                        }
                        error={errors.scope}
                    />
                )}
            </div>

            {data.kind !== 'first_order' && data.scope === 'items' && (
                <div className="space-y-3">
                    <CatalogueItemSearch
                        onPick={({ id, name, sku }) =>
                            setItems((current) =>
                                current.some((item) => item.id === id)
                                    ? current
                                    : [...current, { id, name, sku }],
                            )
                        }
                    />
                    <InputError role="alert" message={itemsError} />
                    {items.length > 0 && (
                        <ul
                            className="max-h-48 divide-y overflow-y-auto panel"
                            aria-label="Chosen items"
                        >
                            {items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-2 px-3 py-1 text-sm"
                                >
                                    <span className="min-w-0 break-words">
                                        {item.name}
                                        {item.sku && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                · {item.sku}
                                            </span>
                                        )}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8 shrink-0"
                                        aria-label={`Remove ${item.name}`}
                                        onClick={() =>
                                            setItems((current) =>
                                                current.filter(
                                                    ({ id }) => id !== item.id,
                                                ),
                                            )
                                        }
                                    >
                                        <X aria-hidden="true" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="promotion-starts_on"
                    label="First day"
                    error={errors.starts_on}
                >
                    <Input {...text('starts_on')} type="date" required />
                </FormField>
                <FormField
                    id="promotion-ends_on"
                    label="Last day"
                    description="Leave it empty for no end."
                    error={errors.ends_on}
                >
                    <Input
                        {...text('ends_on')}
                        type="date"
                        min={data.starts_on}
                    />
                </FormField>
            </div>

            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.is_active}
                    onCheckedChange={(checked) =>
                        setData('is_active', checked === true)
                    }
                />
                Switched on
            </label>
        </FormDialog>
    );
}
