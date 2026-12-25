import { FormField } from '@/components/admin/form-field';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import { MoneyField } from '@/components/money-field';
import { TagInput } from '@/components/tags/tag-input';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, errorWithin, fieldError } from '@/lib/form-errors';
import type {
    CustomFieldFormValues,
    CustomFieldLayoutItem,
    DealPriority,
} from '@/types';

export type DealFieldValues = {
    title: string;
    value: string;
    priority: DealPriority;
    custom_fields: CustomFieldFormValues;
    tags: string[];
};

export const priorityLabels: Record<DealPriority, string> = {
    low: 'Low',
    normal: 'Normal',
    high: 'High',
};

type Props = {
    values: DealFieldValues;
    errors: object;
    customFieldLayout: CustomFieldLayoutItem[];
    /** Without a title the server uses the contact's name (new deals only). */
    isTitleRequired: boolean;
    onChange: (changes: Partial<DealFieldValues>) => void;
};

/** The fields that adding and editing a deal have in common. */
export function DealFields({
    values,
    errors,
    customFieldLayout,
    isTitleRequired,
    onChange,
}: Props) {
    const titleError = fieldError(errors, 'title');
    const valueError = fieldError(errors, 'value');
    const priorityError = fieldError(errors, 'priority');
    const tagsError = errorWithin(errors, 'tags');

    return (
        <>
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="deal-title"
                    label="Title"
                    error={titleError}
                    description={
                        isTitleRequired
                            ? undefined
                            : 'Leave empty to use the name of the contact.'
                    }
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('deal-title', titleError)}
                        value={values.title}
                        onChange={(event) =>
                            onChange({ title: event.target.value })
                        }
                        maxLength={255}
                        required={isTitleRequired}
                    />
                </FormField>
                <MoneyField
                    id="deal-value"
                    label="Value"
                    error={valueError}
                    value={values.value}
                    onChange={(value) => onChange({ value })}
                />
                <FormField
                    id="deal-priority"
                    label="Priority"
                    error={priorityError}
                >
                    <Select
                        value={values.priority}
                        onValueChange={(priority) =>
                            onChange({ priority: priority as DealPriority })
                        }
                    >
                        <SelectTrigger
                            {...controlProps('deal-priority', priorityError)}
                            className="w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {Object.entries(priorityLabels).map(
                                ([priority, label]) => (
                                    <SelectItem key={priority} value={priority}>
                                        {label}
                                    </SelectItem>
                                ),
                            )}
                        </SelectContent>
                    </Select>
                </FormField>
            </div>
            <CustomFieldInputs
                fields={customFieldLayout}
                values={values.custom_fields}
                errors={errors}
                onChange={(custom_fields) => onChange({ custom_fields })}
            />
            <FormField id="deal-tags" label="Tags" error={tagsError}>
                <TagInput
                    id="deal-tags"
                    value={values.tags}
                    onChange={(tags) => onChange({ tags })}
                    error={tagsError}
                />
            </FormField>
        </>
    );
}
