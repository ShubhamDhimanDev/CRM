import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { BookingDetailValues } from '@/types';

type Props = {
    values: BookingDetailValues;
    onChange: (key: keyof BookingDetailValues, value: string) => void;
    errors: object;
};

const fields = [
    { key: 'address_line1', label: 'Address', max: 255 },
    { key: 'address_line2', label: 'Address, second line', max: 255 },
    { key: 'locality', label: 'Town or suburb', max: 100 },
    { key: 'postcode', label: 'Postcode', max: 20 },
] as const;

/** Where a job is, and what the technician should know. */
export function BookingDetailFields({ values, onChange, errors }: Props) {
    const notesError = fieldError(errors, 'notes');

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {fields.map(({ key, label, max }) => (
                <FormField
                    key={key}
                    id={key}
                    label={label}
                    error={fieldError(errors, key)}
                >
                    <Input
                        {...controlProps(key, fieldError(errors, key))}
                        value={values[key] ?? ''}
                        onChange={(event) => onChange(key, event.target.value)}
                        maxLength={max}
                    />
                </FormField>
            ))}
            <FormField
                id="notes"
                label="Notes for the technician"
                description="The customer does not see them."
                error={notesError}
                className="sm:col-span-2"
            >
                <Textarea
                    {...controlProps('notes', notesError)}
                    value={values.notes ?? ''}
                    onChange={(event) => onChange('notes', event.target.value)}
                    maxLength={5000}
                    rows={4}
                />
            </FormField>
        </div>
    );
}
