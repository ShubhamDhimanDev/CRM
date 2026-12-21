import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import { OptionChecklist } from '@/components/option-checklist';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, describedBy } from '@/lib/form-errors';
import type {
    CustomFieldFormValue,
    CustomFieldLayoutItem,
    ListOption,
} from '@/types';

/** The most characters any text field holds. */
const MAX_TEXT = 255;

/** Cannot be an option's value: those start with a letter or digit. */
const NOTHING = '-';

const yesNo: ListOption[] = [
    { value: 'yes', label: 'Yes' },
    { value: 'no', label: 'No' },
];

type Props = {
    id: string;
    field: CustomFieldLayoutItem;
    value: CustomFieldFormValue | undefined;
    error?: string;
    onChange: (value: CustomFieldFormValue) => void;
};

/** One choice, which can be emptied again unless the field is required. */
function ChoiceSelect({
    id,
    options,
    value,
    isRequired,
    error,
    onChange,
}: {
    id: string;
    options: ListOption[];
    value: string | null;
    isRequired: boolean;
    error?: string;
    onChange: (value: string | null) => void;
}) {
    return (
        <Select
            value={value ?? ''}
            onValueChange={(chosen) =>
                onChange(chosen === NOTHING ? null : chosen)
            }
        >
            <SelectTrigger {...controlProps(id, error)} className="w-full">
                <SelectValue placeholder="Choose" />
            </SelectTrigger>
            <SelectContent>
                {!isRequired && value !== null && (
                    <SelectItem value={NOTHING}>Not filled in</SelectItem>
                )}
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** Marks an option that was archived after this record got it. */
function optionsOf({ options }: CustomFieldLayoutItem): ListOption[] {
    return options.map(({ value, label, archived }) => ({
        value,
        label: archived ? `${label} (no longer offered)` : label,
    }));
}

/** The form control of a custom field, by the input its type asks for. */
export function CustomFieldInput({ id, field, value, error, onChange }: Props) {
    const { limits } = field;
    const label = field.isRequired ? field.label : `${field.label} (optional)`;
    const text = typeof value === 'string' ? value : '';

    if (field.input === 'multi-select') {
        return (
            <div className="grid gap-2">
                <p className="text-sm font-medium" aria-hidden="true">
                    {label}
                </p>
                <OptionChecklist
                    options={optionsOf(field)}
                    label={label}
                    value={Array.isArray(value) ? value : []}
                    onChange={onChange}
                    max={limits.maxSelections}
                    error={error}
                    describedBy={describedBy(id)}
                    className="rounded-md border p-2"
                />
                {(field.helpText || limits.maxSelections !== null) && (
                    <p
                        id={`${id}-description`}
                        className="text-sm text-muted-foreground"
                    >
                        {[
                            field.helpText,
                            limits.maxSelections !== null &&
                                `Choose at most ${limits.maxSelections}.`,
                        ]
                            .filter(Boolean)
                            .join(' ')}
                    </p>
                )}
                <InputError id={`${id}-error`} message={error} />
            </div>
        );
    }

    function control() {
        switch (field.input) {
            case 'select':
                return (
                    <ChoiceSelect
                        id={id}
                        options={optionsOf(field)}
                        value={text || null}
                        isRequired={field.isRequired}
                        error={error}
                        onChange={onChange}
                    />
                );
            // Three states: "no" is an answer, "not filled in" is not.
            case 'checkbox':
                return (
                    <ChoiceSelect
                        id={id}
                        options={yesNo}
                        value={
                            typeof value === 'boolean'
                                ? value
                                    ? 'yes'
                                    : 'no'
                                : null
                        }
                        isRequired={field.isRequired}
                        error={error}
                        onChange={(chosen) =>
                            onChange(chosen === null ? null : chosen === 'yes')
                        }
                    />
                );
            case 'number':
                return (
                    <Input
                        {...controlProps(id, error)}
                        type="number"
                        min={limits.min ?? undefined}
                        max={limits.max ?? undefined}
                        step={
                            limits.decimals === null
                                ? 'any'
                                : (10 ** -limits.decimals).toFixed(
                                      limits.decimals,
                                  )
                        }
                        value={text}
                        onChange={(event) =>
                            onChange(event.target.value || null)
                        }
                        required={field.isRequired}
                    />
                );
            case 'date':
                return (
                    <Input
                        {...controlProps(id, error)}
                        type="date"
                        min={limits.min ?? undefined}
                        max={limits.max ?? undefined}
                        value={text}
                        onChange={(event) =>
                            onChange(event.target.value || null)
                        }
                        required={field.isRequired}
                    />
                );
            default:
                return (
                    <Input
                        {...controlProps(id, error)}
                        maxLength={limits.maxLength ?? MAX_TEXT}
                        value={text}
                        onChange={(event) =>
                            onChange(event.target.value || null)
                        }
                        required={field.isRequired}
                    />
                );
        }
    }

    return (
        <FormField
            id={id}
            label={label}
            description={field.helpText}
            error={error}
        >
            {control()}
        </FormField>
    );
}
