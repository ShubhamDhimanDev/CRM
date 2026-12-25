import { useEffect, useRef } from 'react';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { MoneyField } from '@/components/money-field';
import { Input } from '@/components/ui/input';
import { isPriceMethod, priceMethods } from '@/lib/catalogue';
import type { PriceMethod } from '@/lib/catalogue';
import { controlProps } from '@/lib/form-errors';
import type { PriceTarget } from '@/types';

type Props = {
    /** Null when the user may only change sell prices. */
    target: PriceTarget | null;
    method: PriceMethod;
    amount: string;
    errors: Record<string, string>;
    /** After going back from the preview, whose button is gone. */
    takesFocus: boolean;
    onTarget: (target: PriceTarget) => void;
    onMethod: (method: PriceMethod) => void;
    onAmount: (amount: string) => void;
};

const methodOptions = Object.entries(priceMethods).map(
    ([value, { label }]) => ({
        value,
        label,
    }),
);

/** Which price changes, how, and by how much. */
export function PriceChangeFields({
    target,
    method,
    amount,
    errors,
    takesFocus,
    onTarget,
    onMethod,
    onAmount,
}: Props) {
    const fields = useRef<HTMLDivElement>(null);
    const startsWithFocus = useRef(takesFocus);

    useEffect(() => {
        if (startsWithFocus.current) {
            fields.current?.querySelector('input')?.focus();
        }
    }, []);

    return (
        <div ref={fields} className="grid gap-4">
            {target && (
                <SelectField
                    id="price-target"
                    label="Price"
                    options={[
                        { value: 'sell', label: 'Sell price' },
                        { value: 'cost', label: 'Cost price' },
                    ]}
                    value={target}
                    onChange={(chosen) =>
                        onTarget(chosen === 'cost' ? 'cost' : 'sell')
                    }
                    error={errors.target}
                />
            )}
            <SelectField
                id="price-method"
                label="Change"
                options={methodOptions}
                value={method}
                onChange={(chosen) => {
                    if (isPriceMethod(chosen)) {
                        onMethod(chosen);
                    }
                }}
                error={errors.operation}
            />
            {priceMethods[method].operation === 'percent' ? (
                <FormField
                    id="price-value"
                    label="Percentage"
                    description="Such as 5 or 2.5. New prices are rounded to amounts people can pay."
                    error={errors.value}
                >
                    <Input
                        {...controlProps('price-value', errors.value)}
                        inputMode="decimal"
                        maxLength={20}
                        required
                        value={amount}
                        onChange={(event) => onAmount(event.target.value)}
                    />
                </FormField>
            ) : (
                <MoneyField
                    id="price-value"
                    label={method === 'set' ? 'New price' : 'Amount'}
                    description={
                        method === 'set'
                            ? 'Every one of these items gets exactly this price.'
                            : undefined
                    }
                    value={amount}
                    error={errors.value}
                    required
                    onChange={onAmount}
                />
            )}
        </div>
    );
}
