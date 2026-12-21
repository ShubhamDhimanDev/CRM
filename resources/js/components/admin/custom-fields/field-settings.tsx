import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { CustomFieldSummary, CustomFieldTypeSummary } from '@/types';

type Config = CustomFieldSummary['config'];

type Setting = {
    label: string;
    description?: string;
    min?: number;
    max?: number;
    step?: number | 'any';
};

const countSettings: Record<string, Setting> = {
    max_length: { label: 'Longest text (characters)', min: 1, max: 255 },
    decimals: {
        label: 'Decimal places',
        description: 'From 0 to 6. Empty means as entered.',
        min: 0,
        max: 6,
    },
    max_selections: { label: 'Most options to choose', min: 1, max: 200 },
};

const boundLabels: Record<string, [forDates: string, forNumbers: string]> = {
    min: ['Earliest date', 'Lowest value'],
    max: ['Latest date', 'Highest value'],
};

/**
 * The limits of a field, by its type. Settings of an extension's type that
 * are not known here are not shown; they keep the value they have.
 */
export function FieldSettings({
    type,
    config,
    errors,
    onChange,
}: {
    type: CustomFieldTypeSummary;
    config: Config;
    errors: object;
    onChange: (config: Config) => void;
}) {
    const shown = type.settings.filter(
        (name) => name in countSettings || name in boundLabels,
    );

    if (shown.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {shown.map((name) => {
                const id = `field-${name}`;
                const error = fieldError(errors, `config.${name}`);
                const isDate = name in boundLabels && type.input === 'date';
                const setting: Setting = countSettings[name] ?? {
                    label: boundLabels[name][isDate ? 0 : 1],
                    description: isDate
                        ? 'Such as 2026-01-31, today, or today +30 days.'
                        : undefined,
                    step: 'any',
                };

                return (
                    <FormField
                        key={name}
                        id={id}
                        label={setting.label}
                        description={setting.description}
                        error={error}
                    >
                        <Input
                            {...controlProps(id, error)}
                            type={isDate ? 'text' : 'number'}
                            min={setting.min}
                            max={setting.max}
                            step={isDate ? undefined : (setting.step ?? 1)}
                            value={String(config[name] ?? '')}
                            onChange={(event) =>
                                onChange({
                                    ...config,
                                    [name]: event.target.value,
                                })
                            }
                        />
                    </FormField>
                );
            })}
        </div>
    );
}
