import { FormField } from '@/components/admin/form-field';
import { MoneyField } from '@/components/money-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps } from '@/lib/form-errors';
import type { DiscountValues } from '@/lib/document-builder';
import type { DiscountType } from '@/types';

type Props = {
    /** Starts the ids of the two fields. */
    id: string;
    labelContext: string;
    currency: string;
    values: DiscountValues;
    typeError?: string;
    valueError?: string;
    onChange: (changes: DiscountValues) => void;
};

/** A select cannot hold an empty value. */
const NONE = 'none';

/** A discount in percent or as an amount, on a line or on the whole document. */
export function DiscountFields({
    id,
    labelContext,
    currency,
    values,
    typeError,
    valueError,
    onChange,
}: Props) {
    const { discount_type: type, discount_value: value } = values;
    const valueField = {
        id: `${id}-discount-value`,
        labelContext,
        error: valueError,
    };
    const changeValue = (discount_value: string) =>
        onChange({ discount_type: type, discount_value });

    return (
        <>
            <FormField
                id={`${id}-discount-type`}
                label="Discount"
                labelContext={labelContext}
                error={typeError ?? (type === null ? valueError : undefined)}
            >
                <Select
                    value={type ?? NONE}
                    onValueChange={(choice) =>
                        onChange({
                            discount_type:
                                choice === NONE
                                    ? null
                                    : (choice as DiscountType),
                            discount_value: '',
                        })
                    }
                >
                    <SelectTrigger
                        {...controlProps(`${id}-discount-type`, typeError)}
                        className="w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={NONE}>None</SelectItem>
                        <SelectItem value="percent">Percent</SelectItem>
                        <SelectItem value="amount">Amount</SelectItem>
                    </SelectContent>
                </Select>
            </FormField>
            {type === 'percent' && (
                <FormField {...valueField} label="Discount (%)">
                    <Input
                        {...controlProps(valueField.id, valueError)}
                        inputMode="decimal"
                        maxLength={30}
                        required
                        value={value}
                        onChange={(event) => changeValue(event.target.value)}
                    />
                </FormField>
            )}
            {type === 'amount' && (
                <MoneyField
                    {...valueField}
                    label="Discount"
                    currency={currency}
                    required
                    value={value}
                    onChange={changeValue}
                />
            )}
        </>
    );
}
