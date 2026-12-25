import { FormField } from '@/components/admin/form-field';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';

const TEXT_MAX = 5000;

type Props = {
    id: string;
    label: string;
    description: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
};

/** A longer text that prints on a quote or invoice. */
export function DocumentTextField({ value, onChange, ...field }: Props) {
    return (
        <FormField {...field}>
            <Textarea
                {...controlProps(field.id, field.error)}
                maxLength={TEXT_MAX}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </FormField>
    );
}
