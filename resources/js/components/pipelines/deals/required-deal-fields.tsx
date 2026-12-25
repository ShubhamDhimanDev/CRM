import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import { MoneyField } from '@/components/money-field';
import { fieldError } from '@/lib/form-errors';
import { requiredCustomFields } from '@/lib/required-fields';
import type { CustomFieldFormValues, CustomFieldLayoutItem } from '@/types';

type Props = {
    /** `value` and `custom_fields.<key>`, as the server names them. */
    fields: string[];
    customFieldLayout: CustomFieldLayoutItem[];
    value: string;
    customFields: CustomFieldFormValues;
    errors: object;
    onValueChange: (value: string) => void;
    onCustomFieldsChange: (values: CustomFieldFormValues) => void;
};

/** The fields a stage requires that the deal does not have yet. */
export function RequiredDealFields({
    fields,
    customFieldLayout,
    value,
    customFields,
    errors,
    onValueChange,
    onCustomFieldsChange,
}: Props) {
    const valueError = fieldError(errors, 'value');

    return (
        <>
            {fields.includes('value') && (
                <MoneyField
                    id="required-value"
                    label="Value"
                    error={valueError}
                    required
                    value={value}
                    onChange={onValueChange}
                />
            )}
            <CustomFieldInputs
                fields={requiredCustomFields(customFieldLayout, fields)}
                values={customFields}
                errors={errors}
                onChange={onCustomFieldsChange}
            />
        </>
    );
}
