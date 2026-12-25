import type { ReactNode } from 'react';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { useCurrency } from '@/hooks/use-currency';
import { controlProps } from '@/lib/form-errors';

type Props = {
    id: string;
    /** The currency is added to it: "Value (AUD)". */
    label: string;
    /** Screen-reader context for repeated labels, such as "line 2". */
    labelContext?: string;
    /** The code of a document's own currency; otherwise the install's. */
    currency?: string;
    value: string;
    error?: string;
    description?: ReactNode;
    required?: boolean;
    onChange: (value: string) => void;
};

/** A text box for an amount. */
export function MoneyField({
    id,
    label,
    labelContext,
    currency,
    value,
    error,
    description,
    required,
    onChange,
}: Props) {
    const code = useCurrency()?.code;
    const shownCode = currency ?? code;

    return (
        <FormField
            id={id}
            label={shownCode ? `${label} (${shownCode})` : label}
            labelContext={labelContext}
            error={error}
            description={description}
        >
            <Input
                {...controlProps(id, error)}
                inputMode="decimal"
                maxLength={30}
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </FormField>
    );
}
