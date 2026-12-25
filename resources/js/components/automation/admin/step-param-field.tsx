import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { controlProps } from '@/lib/form-errors';
import type { StepField, StepParam } from '@/types';

type Props = {
    id: string;
    field: StepField;
    /** Tells apart the same field of several steps, such as "step 2". */
    context: string;
    value: StepParam;
    error?: string;
    onChange: (value: StepParam) => void;
};

/** One value of a rule step, with the input its type asks for. */
export function StepParamField({
    id,
    field,
    context,
    value,
    error,
    onChange,
}: Props) {
    if (field.type === 'select') {
        return (
            <SelectField
                id={id}
                label={field.label}
                description={field.description}
                options={field.options}
                value={value === null ? null : String(value)}
                onChange={onChange}
                placeholder="Choose one"
                error={error}
            />
        );
    }

    if (field.type === 'switch') {
        return (
            <div className="grid gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        {...controlProps(id, error)}
                        checked={value === true}
                        onCheckedChange={(checked) =>
                            onChange(checked === true)
                        }
                    />
                    {field.label}
                    <span className="sr-only"> ({context})</span>
                </label>
                {field.description && (
                    <p
                        id={`${id}-description`}
                        className="text-sm text-muted-foreground"
                    >
                        {field.description}
                    </p>
                )}
                <InputError id={`${id}-error`} message={error} />
            </div>
        );
    }

    const isNumber = field.type === 'number';

    return (
        <FormField
            id={id}
            label={field.label}
            labelContext={context}
            description={field.description}
            error={error}
        >
            <Input
                {...controlProps(id, error)}
                type={isNumber ? 'number' : 'text'}
                value={value === null ? '' : String(value)}
                onChange={({ target }) => {
                    if (target.value === '') {
                        onChange(null);
                    } else {
                        onChange(
                            isNumber ? Number(target.value) : target.value,
                        );
                    }
                }}
            />
        </FormField>
    );
}
