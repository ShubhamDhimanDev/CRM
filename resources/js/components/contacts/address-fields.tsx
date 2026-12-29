import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { controlProps } from '@/lib/form-errors';

type AddressKey =
    | 'address_line1'
    | 'address_line2'
    | 'locality'
    | 'region'
    | 'postcode'
    | 'country_code';

type AddressField = {
    key: AddressKey;
    label: string;
    autoComplete: string;
    maxLength: number;
    wide?: boolean;
    description?: string;
};

const addressFields: AddressField[] = [
    {
        key: 'address_line1',
        label: 'Address line 1',
        autoComplete: 'address-line1',
        maxLength: 255,
        wide: true,
    },
    {
        key: 'address_line2',
        label: 'Address line 2',
        autoComplete: 'address-line2',
        maxLength: 255,
        wide: true,
    },
    {
        key: 'locality',
        label: 'Town or suburb',
        autoComplete: 'address-level2',
        maxLength: 100,
    },
    {
        key: 'region',
        label: 'State or region',
        autoComplete: 'address-level1',
        maxLength: 100,
    },
    {
        key: 'postcode',
        label: 'Postcode',
        autoComplete: 'postal-code',
        maxLength: 20,
    },
    {
        key: 'country_code',
        label: 'Country code',
        autoComplete: 'country',
        maxLength: 2,
        description:
            'Two letters, such as AU. Leave empty for the business country.',
    },
];

type Props = {
    /** Starts the ids, such as `contact`. */
    idPrefix: string;
    values: Record<AddressKey, string>;
    errors: Partial<Record<AddressKey, string>>;
    onChange: (key: AddressKey, value: string) => void;
};

/** The address in the form of a contact or a company. */
export function AddressFields({ idPrefix, values, errors, onChange }: Props) {
    return (
        <fieldset className="grid min-w-0 gap-4 sm:grid-cols-2">
            <legend className="mb-4 text-base font-medium">Address</legend>
            {addressFields.map((field) => {
                const id = `${idPrefix}-${field.key}`;
                const error = errors[field.key];

                return (
                    <FormField
                        key={field.key}
                        id={id}
                        label={field.label}
                        error={error}
                        description={field.description}
                        className={field.wide ? 'sm:col-span-2' : undefined}
                    >
                        <Input
                            {...controlProps(id, error)}
                            value={values[field.key]}
                            onChange={(event) =>
                                onChange(
                                    field.key,
                                    field.key === 'country_code'
                                        ? event.target.value.toUpperCase()
                                        : event.target.value,
                                )
                            }
                            autoComplete={field.autoComplete}
                            maxLength={field.maxLength}
                        />
                    </FormField>
                );
            })}
        </fieldset>
    );
}
