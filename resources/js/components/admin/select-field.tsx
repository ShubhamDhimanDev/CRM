import type { ReactNode } from 'react';
import { FormField } from '@/components/admin/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps } from '@/lib/form-errors';
import type { ListOption } from '@/types';

/** The select cannot hold an empty value, so "nothing chosen" has its own. */
const NONE = '__none__';

type Props = {
    id: string;
    label: string;
    description?: ReactNode;
    options: ListOption[];
    /** Null for the choice named by `emptyLabel`. */
    value: string | null;
    onChange: (value: string | null) => void;
    /** Offers "nothing" as a choice, under this name. */
    emptyLabel?: string;
    placeholder?: string;
    error?: string;
};

/** One choice from a short list, with its label, help text and error. */
export function SelectField({
    id,
    label,
    description,
    options,
    value,
    onChange,
    emptyLabel,
    placeholder,
    error,
}: Props) {
    return (
        <FormField
            id={id}
            label={label}
            description={description}
            error={error}
        >
            <Select
                value={value ?? (emptyLabel ? NONE : '')}
                onValueChange={(chosen) =>
                    onChange(chosen === NONE ? null : chosen)
                }
            >
                <SelectTrigger {...controlProps(id, error)} className="w-full">
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    {emptyLabel && (
                        <SelectItem value={NONE}>{emptyLabel}</SelectItem>
                    )}
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </FormField>
    );
}
