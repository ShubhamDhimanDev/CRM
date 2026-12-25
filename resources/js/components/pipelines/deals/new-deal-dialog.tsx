import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { store } from '@/actions/App/Modules/Leads/Http/Controllers/ManualLeadController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { ContactPicker } from '@/components/contacts/contact-picker';
import { DealFields } from '@/components/pipelines/deals/deal-fields';
import type { DealFieldValues } from '@/components/pipelines/deals/deal-fields';
import type { PickedRecord } from '@/components/record-picker';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    CustomFieldLayoutItem,
    PipelineChoice,
    PipelineLabelsSettingsValues,
} from '@/types';

type Props = {
    pipelines: PipelineChoice[];
    /** The pipeline to start with; else the default one. */
    pipelineId?: number;
    customFieldLayout: CustomFieldLayoutItem[];
    labels: PipelineLabelsSettingsValues;
    onClose: () => void;
    onReturnFocus: () => void;
};

type ContactField = 'first_name' | 'last_name' | 'email' | 'phone';

type NewDealValues = DealFieldValues &
    Record<ContactField, string> & {
        contact_id: number | null;
        pipeline_id: number | null;
        apply_assignment_rules: boolean;
    };

const contactFields: {
    key: ContactField;
    label: string;
    type?: 'email' | 'tel';
    maxLength: number;
}[] = [
    { key: 'first_name', label: 'First name', maxLength: 100 },
    { key: 'last_name', label: 'Last name', maxLength: 100 },
    { key: 'email', label: 'Email', type: 'email', maxLength: 255 },
    { key: 'phone', label: 'Phone', type: 'tel', maxLength: 40 },
];

/** Errors of these belong to no box that is shown. */
const formErrors = ['source', 'stage_id', 'owner_id', 'team_id'];

/**
 * Adds a deal by hand for an existing or a new contact. It is taken in as a
 * lead, so the server may add it to the contact's recent open deal instead.
 */
export function NewDealDialog({
    pipelines,
    pipelineId,
    customFieldLayout,
    labels,
    onClose,
    onReturnFocus,
}: Props) {
    const [isNewContact, setIsNewContact] = useState(false);
    const [contact, setContact] = useState<PickedRecord | null>(null);
    const [isContactMissing, setIsContactMissing] = useState(false);
    const form = useForm<NewDealValues>({
        contact_id: null,
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        pipeline_id:
            pipelineId ??
            (pipelines.find(({ isDefault }) => isDefault) ?? pipelines.at(0))
                ?.id ??
            null,
        title: '',
        value: '',
        priority: 'normal',
        custom_fields: {},
        tags: [],
        apply_assignment_rules: false,
    });
    const singular = labels.singular.toLowerCase();
    const pipelineError = fieldError(form.errors, 'pipeline_id');
    const contactError =
        fieldError(form.errors, 'contact_id') ??
        (isContactMissing
            ? 'Choose a contact, or enter a new one.'
            : undefined);

    function submit() {
        if (!isNewContact && contact === null) {
            setIsContactMissing(true);
            document.getElementById('deal-contact')?.focus();

            return;
        }

        // Only the contact that is shown counts.
        form.transform((data) => ({
            ...data,
            contact_id: isNewContact ? null : (contact?.id ?? null),
            ...(isNewContact
                ? {}
                : { first_name: '', last_name: '', email: '', phone: '' }),
        }));
        form.submit(store(), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <FormDialog
            title={`Add a ${singular}`}
            description={`Choose the contact the ${singular} is for, or enter a new one.`}
            submitLabel={`Add ${singular}`}
            isProcessing={form.processing}
            error={
                formErrors
                    .map((key) => fieldError(form.errors, key))
                    .find(Boolean) ??
                (pipelines.length < 2 ? pipelineError : undefined)
            }
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <fieldset className="grid min-w-0 gap-4">
                <legend className="mb-4 text-base font-medium">Contact</legend>
                <ToggleGroup
                    type="single"
                    variant="outline"
                    className="w-full"
                    aria-label="Contact"
                    value={isNewContact ? 'new' : 'existing'}
                    onValueChange={(value) => {
                        // Pressing the chosen one again sends nothing.
                        if (value) {
                            setIsNewContact(value === 'new');
                            setIsContactMissing(false);
                        }
                    }}
                >
                    <ToggleGroupItem value="existing">
                        Existing contact
                    </ToggleGroupItem>
                    <ToggleGroupItem value="new">New contact</ToggleGroupItem>
                </ToggleGroup>

                {isNewContact ? (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {contactFields.map(
                            ({ key, label, type, maxLength }) => {
                                const id = `deal-contact-${key}`;
                                const error = fieldError(form.errors, key);

                                return (
                                    <FormField
                                        key={key}
                                        id={id}
                                        label={label}
                                        error={error}
                                    >
                                        <Input
                                            {...controlProps(id, error)}
                                            type={type ?? 'text'}
                                            autoComplete="off"
                                            maxLength={maxLength}
                                            value={form.data[key]}
                                            onChange={(event) =>
                                                form.setData(
                                                    key,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                );
                            },
                        )}
                        <p className="text-sm text-muted-foreground sm:col-span-2">
                            Enter at least a name, an email or a phone number. A
                            contact with the same email or phone is used again.
                        </p>
                    </div>
                ) : (
                    <FormField
                        id="deal-contact"
                        label="Find a contact"
                        error={contactError}
                    >
                        <ContactPicker
                            id="deal-contact"
                            value={contact}
                            error={contactError}
                            onChange={(picked) => {
                                setContact(picked);
                                setIsContactMissing(false);
                                form.clearErrors('contact_id');
                            }}
                        />
                    </FormField>
                )}
            </fieldset>

            {pipelines.length > 1 && (
                <FormField
                    id="deal-pipeline"
                    label="Pipeline"
                    error={pipelineError}
                >
                    <Select
                        value={String(form.data.pipeline_id ?? '')}
                        onValueChange={(value) =>
                            form.setData('pipeline_id', Number(value))
                        }
                    >
                        <SelectTrigger
                            {...controlProps('deal-pipeline', pipelineError)}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose" />
                        </SelectTrigger>
                        <SelectContent>
                            {pipelines.map(({ id, name }) => (
                                <SelectItem key={id} value={String(id)}>
                                    {name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
            )}

            <DealFields
                values={form.data}
                errors={form.errors}
                customFieldLayout={customFieldLayout}
                isTitleRequired={false}
                onChange={(changes) =>
                    form.setData((data) => ({ ...data, ...changes }))
                }
            />

            <div className="grid gap-1">
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.apply_assignment_rules}
                        aria-describedby="deal-assignment-description"
                        onCheckedChange={(checked) =>
                            form.setData(
                                'apply_assignment_rules',
                                checked === true,
                            )
                        }
                    />
                    Let the assignment rules choose the owner
                </label>
                <p
                    id="deal-assignment-description"
                    className="text-sm text-muted-foreground"
                >
                    Otherwise the {singular} is yours.
                </p>
            </div>
        </FormDialog>
    );
}
