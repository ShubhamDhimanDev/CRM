import { useId } from 'react';
import { CustomFieldInput } from '@/components/custom-fields/custom-field-input';
import { groupCustomFields } from '@/lib/custom-fields';
import { errorWithin } from '@/lib/form-errors';
import type { CustomFieldFormValues, CustomFieldLayoutItem } from '@/types';

type Props = {
    /** From `CustomFields::layoutFor()`. */
    fields: CustomFieldLayoutItem[];
    values: CustomFieldFormValues;
    /** The form's errors, keyed `custom_fields.<key>`. */
    errors: object;
    /** Send the values as `custom_fields`. */
    onChange: (values: CustomFieldFormValues) => void;
};

/**
 * The custom fields of a record's form, after its standard fields: the right
 * control for every type, under the headings the admin gave them.
 */
export function CustomFieldInputs({ fields, values, errors, onChange }: Props) {
    const formId = useId();

    return groupCustomFields(fields).map((group) => (
        <fieldset key={group.label ?? ''} className="grid min-w-0 gap-6">
            {group.label ? (
                <legend className="mb-4 text-base font-medium">
                    {group.label}
                </legend>
            ) : (
                <legend className="sr-only">More fields</legend>
            )}
            {group.fields.map((field) => (
                <CustomFieldInput
                    key={field.key}
                    id={`${formId}-${field.key}`}
                    field={field}
                    value={values[field.key]}
                    error={errorWithin(errors, `custom_fields.${field.key}`)}
                    onChange={(value) =>
                        onChange({ ...values, [field.key]: value })
                    }
                />
            ))}
        </fieldset>
    ));
}
