import { FormField } from '@/components/admin/form-field';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { ProviderField } from '@/types';

export type ProviderFieldValues = {
    settings: Record<string, string>;
    credentials: Record<string, string>;
};

type Props = {
    fields: ProviderField[];
    values: ProviderFieldValues;
    errors: object;
    /** Whether a value is stored for this secret. */
    isSecretSet: (key: string) => boolean;
    onChange: (values: ProviderFieldValues) => void;
};

/** Empty secrets, and each plain field with what is stored of it. */
export function startingValues(
    fields: ProviderField[],
    stored: (key: string) => string | null | undefined,
): ProviderFieldValues {
    const entries = (isSecret: boolean, value: (key: string) => string) =>
        Object.fromEntries(
            fields
                .filter(({ secret }) => secret === isSecret)
                .map(({ key }) => [key, value(key)]),
        );

    return {
        settings: entries(false, (key) => stored(key) ?? ''),
        credentials: entries(true, () => ''),
    };
}

/**
 * The values a provider asks for: plain ones first, then the secrets, which
 * stay as they are when left empty.
 */
export function ProviderFields({
    fields,
    values,
    errors,
    isSecretSet,
    onChange,
}: Props) {
    const ordered = [...fields].sort(
        (a, b) => Number(a.secret) - Number(b.secret),
    );

    return ordered.map((field) => {
        const group = field.secret ? 'credentials' : 'settings';
        const id = `provider-${group}-${field.key}`;
        const error = fieldError(errors, `${group}.${field.key}`);
        const isSet = field.secret && isSecretSet(field.key);
        const description = [
            field.required ? null : 'Optional.',
            field.help,
            isSet ? 'Set. Leave empty to keep the current value.' : null,
        ]
            .filter(Boolean)
            .join(' ');
        const control = {
            ...controlProps(id, error),
            value: values[group][field.key],
            onChange: (event: { target: { value: string } }) =>
                onChange({
                    ...values,
                    [group]: {
                        ...values[group],
                        [field.key]: event.target.value,
                    },
                }),
            spellCheck: false,
            required: field.required && !isSet,
        };

        return (
            <FormField
                key={field.key}
                id={id}
                label={field.label}
                error={error}
                description={description || undefined}
            >
                {field.secret ? (
                    <PasswordInput {...control} autoComplete="new-password" />
                ) : (
                    <Input {...control} />
                )}
            </FormField>
        );
    });
}
