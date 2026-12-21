import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/CustomFieldController';
import { FieldOptionsEditor } from '@/components/admin/custom-fields/field-options-editor';
import type { OptionDraft } from '@/components/admin/custom-fields/field-options-editor';
import { FieldSettings } from '@/components/admin/custom-fields/field-settings';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    CustomFieldRecordType,
    CustomFieldSummary,
    CustomFieldTypeSummary,
} from '@/types';

type Props = {
    recordType: CustomFieldRecordType;
    fieldTypes: CustomFieldTypeSummary[];
    /** The field to change; leave out to add one. */
    field?: CustomFieldSummary;
    /** Section names already in use, offered as suggestions. */
    groups: string[];
    onClose: () => void;
    onReturnFocus: () => void;
};

type FormValues = {
    label: string;
    key: string;
    type: string;
    config: CustomFieldSummary['config'];
    options: OptionDraft[];
    is_required: boolean;
    help_text: string;
    group: string;
    show_on_documents: boolean;
};

/** Adds a custom field, or changes everything but its key and type. */
export function CustomFieldFormDialog({
    recordType,
    fieldTypes,
    field,
    groups,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm<FormValues>({
        label: field?.label ?? '',
        key: field?.key ?? '',
        type: field?.type ?? '',
        config: field?.config ?? {},
        options: (field?.options ?? []).map((option) => ({
            ...option,
            id: option.value,
        })),
        is_required: field?.isRequired ?? false,
        help_text: field?.helpText ?? '',
        group: field?.group ?? '',
        show_on_documents: field?.showOnDocuments ?? false,
    });
    const { data, setData, errors } = form;
    const type = fieldTypes.find(({ key }) => key === data.type);

    function submit() {
        form.transform((values) => ({
            ...values,
            options: type?.usesOptions
                ? values.options.map(({ value, label, colour, archived }) => ({
                      value,
                      label,
                      colour,
                      archived,
                  }))
                : null,
        }));
        form.submit(field ? update(field.id) : store(recordType.alias), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title={field ? `Edit ${field.label}` : 'Add a custom field'}
            description={`Shown on the forms and pages of ${recordType.pluralLabel.toLowerCase()}, after the standard fields.`}
            submitLabel={field ? 'Save' : 'Add field'}
            isProcessing={form.processing}
            error={fieldError(errors, 'entity') ?? fieldError(errors, 'config')}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="field-label" label="Name" error={errors.label}>
                <Input
                    {...controlProps('field-label', errors.label)}
                    value={data.label}
                    onChange={(event) => setData('label', event.target.value)}
                    maxLength={100}
                    required
                />
            </FormField>

            {field ? (
                <p className="text-sm text-muted-foreground">
                    Type: {type?.label ?? field.type}. Key:{' '}
                    <code>{field.key}</code>. These cannot be changed, because
                    records and imports depend on them.
                </p>
            ) : (
                <>
                    <FormField
                        id="field-type"
                        label="Type"
                        description="This cannot be changed later."
                        error={errors.type}
                    >
                        <Select
                            value={data.type}
                            onValueChange={(value) =>
                                setData((values) => ({
                                    ...values,
                                    type: value,
                                    config: {},
                                }))
                            }
                        >
                            <SelectTrigger
                                {...controlProps('field-type', errors.type)}
                                className="w-full"
                            >
                                <SelectValue placeholder="Choose a type" />
                            </SelectTrigger>
                            <SelectContent>
                                {fieldTypes.map(({ key, label }) => (
                                    <SelectItem key={key} value={key}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        id="field-key"
                        label="Key (optional)"
                        description="The column name in imports and exports. Leave it empty to make one from the name. This cannot be changed later."
                        error={errors.key}
                    >
                        <Input
                            {...controlProps('field-key', errors.key)}
                            value={data.key}
                            onChange={(event) =>
                                setData('key', event.target.value)
                            }
                            maxLength={64}
                            spellCheck={false}
                        />
                    </FormField>
                </>
            )}

            {type?.usesOptions && (
                <FieldOptionsEditor
                    options={data.options}
                    errors={errors}
                    onChange={(options) => setData('options', options)}
                />
            )}

            {type && (
                <FieldSettings
                    type={type}
                    config={data.config}
                    errors={errors}
                    onChange={(config) => setData('config', config)}
                />
            )}

            <FormField
                id="field-help"
                label="Help text (optional)"
                error={errors.help_text}
            >
                <Input
                    {...controlProps('field-help', errors.help_text)}
                    value={data.help_text}
                    onChange={(event) =>
                        setData('help_text', event.target.value)
                    }
                    maxLength={255}
                />
            </FormField>

            <FormField
                id="field-group"
                label="Section (optional)"
                description="Fields with the same section are shown together under this heading."
                error={errors.group}
            >
                <Input
                    {...controlProps('field-group', errors.group)}
                    value={data.group}
                    onChange={(event) => setData('group', event.target.value)}
                    list="field-groups"
                    maxLength={100}
                />
                <datalist id="field-groups">
                    {groups.map((group) => (
                        <option key={group} value={group} />
                    ))}
                </datalist>
            </FormField>

            <div className="grid gap-3">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={data.is_required}
                        onCheckedChange={(checked) =>
                            setData('is_required', checked === true)
                        }
                    />
                    Must be filled in
                </label>
                <InputError message={errors.is_required} />

                {recordType.onDocuments && (
                    <>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={data.show_on_documents}
                                onCheckedChange={(checked) =>
                                    setData(
                                        'show_on_documents',
                                        checked === true,
                                    )
                                }
                            />
                            Print on quotes and invoices
                        </label>
                        <InputError message={errors.show_on_documents} />
                    </>
                )}
            </div>
        </FormDialog>
    );
}
