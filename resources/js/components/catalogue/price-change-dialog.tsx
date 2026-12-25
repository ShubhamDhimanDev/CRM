import { useForm, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import {
    preview as previewRoute,
    store,
} from '@/actions/App/Modules/Catalogue/Http/Controllers/PriceChangeController';
import { FormDialog } from '@/components/admin/form-dialog';
import { PriceChangeFields } from '@/components/catalogue/price-change-fields';
import { PriceChangePreviewTable } from '@/components/catalogue/price-change-preview-table';
import { useCurrency } from '@/hooks/use-currency';
import { describePriceChange, priceMethods } from '@/lib/catalogue';
import type { PriceMethod } from '@/lib/catalogue';
import { errorWithin } from '@/lib/form-errors';
import { describeFilter } from '@/lib/list-filters';
import { filterQuery } from '@/lib/list-state';
import type {
    ListSchema,
    ListState,
    PriceChangePreview,
    PriceTarget,
} from '@/types';

type Props = {
    listSchema: ListSchema;
    /** What the list shows now: these items get the new prices. */
    listState: ListState;
    canViewCost: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** The items the change is about, in the words of the list. */
function describeSelection(schema: ListSchema, state: ListState): string {
    const parts = state.filters.map((active) =>
        describeFilter(
            schema.filters.find(({ key }) => key === active.filter),
            active,
        ),
    );

    if (state.search !== '') {
        parts.push(`found for “${state.search}”`);
    }

    return parts.length > 0
        ? `This is about every item the list shows now, on all its pages (${parts.join('; ')}).`
        : 'The list has no filters now, so this is about every item, archived ones too.';
}

/**
 * Changes the prices of all items in the list, in two steps: how, and then a
 * preview from the server that has to be confirmed. The server refuses the
 * change when prices were changed after that preview.
 */
export function PriceChangeDialog({
    listSchema,
    listState,
    canViewCost,
    onClose,
    onReturnFocus,
}: Props) {
    const [target, setTarget] = useState<PriceTarget>('sell');
    const [method, setMethod] = useState<PriceMethod>('raise_percent');
    const [amount, setAmount] = useState('');
    const [preview, setPreview] = useState<PriceChangePreview | null>(null);
    const [isBack, setIsBack] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const previewing = useHttp<Record<string, never>, PriceChangePreview>({});
    const applying = useForm({});
    const currency = useCurrency();

    const { operation, isLower } = priceMethods[method];
    const value = isLower ? `-${amount.trim()}` : amount.trim();
    const change = {
        filters: listState.filters.map(filterQuery),
        search: listState.search,
        target,
        operation,
        value,
    };

    function showPreview() {
        setErrors({});
        previewing.transform(() => change);
        previewing
            .submit(previewRoute(), {
                onSuccess: (answer) =>
                    answer.count > 0
                        ? setPreview(answer)
                        : setErrors({
                              price_change:
                                  'No item in the list has this price.',
                          }),
                onError: (refused) =>
                    setErrors(refused as Record<string, string>),
            })
            .catch(() =>
                setErrors({
                    price_change:
                        'The preview could not be made. Check your connection and try again.',
                }),
            );
    }

    function apply({ previousChangeId }: PriceChangePreview) {
        applying.transform(() => ({
            ...change,
            previous_change_id: previousChangeId,
        }));
        applying.submit(store(), {
            preserveScroll: true,
            onSuccess: onClose,
            // What was refused has to be looked at again.
            onError: (refused) => {
                setErrors(refused as Record<string, string>);
                goBack();
            },
        });
    }

    function goBack() {
        setIsBack(true);
        setPreview(null);
    }

    return (
        <FormDialog
            title={preview ? 'Check the new prices' : 'Change many prices'}
            description={
                preview
                    ? 'Nothing is changed yet.'
                    : describeSelection(listSchema, listState)
            }
            submitLabel={
                preview
                    ? `Change ${preview.count.toLocaleString()} ${preview.count === 1 ? 'price' : 'prices'}`
                    : 'Show the preview'
            }
            isProcessing={previewing.processing || applying.processing}
            error={errors.price_change ?? errorWithin(errors, 'filters')}
            onSubmit={() => (preview ? apply(preview) : showPreview())}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {preview ? (
                <PriceChangePreviewTable
                    title={describePriceChange(
                        target === 'cost' ? 'Cost price' : 'Sell price',
                        operation,
                        value,
                        currency,
                    )}
                    preview={preview}
                    isLocked={applying.processing}
                    onBack={goBack}
                />
            ) : (
                <PriceChangeFields
                    target={canViewCost ? target : null}
                    method={method}
                    amount={amount}
                    errors={errors}
                    takesFocus={isBack}
                    onTarget={setTarget}
                    onMethod={setMethod}
                    onAmount={setAmount}
                />
            )}
        </FormDialog>
    );
}
