import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { ImportOption, ImportOptionValue } from '@/types';

type Props = {
    options: ImportOption[];
    values: Record<string, ImportOptionValue>;
    errors: object;
    onChange: (key: string, value: ImportOptionValue) => void;
};

/** The choices that hold for every row, such as the owner. */
export function ImportOptions({ options, values, errors, onChange }: Props) {
    return (
        <div className="grid max-w-xl gap-5">
            {options.map((option) => {
                const id = `import-option-${option.key}`;
                const error = fieldError(errors, `options.${option.key}`);
                const value = values[option.key];

                if (option.choices !== null) {
                    return (
                        <SelectField
                            key={option.key}
                            id={id}
                            label={option.label}
                            description={option.help}
                            options={option.choices}
                            value={typeof value === 'string' ? value : null}
                            emptyLabel={option.emptyLabel ?? undefined}
                            placeholder="Choose one"
                            error={error}
                            onChange={(chosen) => onChange(option.key, chosen)}
                        />
                    );
                }

                return (
                    <div key={option.key} className="flex items-start gap-3">
                        <Switch
                            {...controlProps(id, error)}
                            checked={value === true}
                            onCheckedChange={(isOn) =>
                                onChange(option.key, isOn)
                            }
                        />
                        <div className="grid gap-1">
                            <Label htmlFor={id}>{option.label}</Label>
                            {option.help && (
                                <p
                                    id={`${id}-description`}
                                    className="text-sm text-muted-foreground"
                                >
                                    {option.help}
                                </p>
                            )}
                            <InputError id={`${id}-error`} message={error} />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
