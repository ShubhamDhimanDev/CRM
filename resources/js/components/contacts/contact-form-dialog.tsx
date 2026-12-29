import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    store,
    update,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { AddressFields } from '@/components/contacts/address-fields';
import { CompanyPicker } from '@/components/contacts/company-picker';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import type { PickedRecord } from '@/components/record-picker';
import { TagInput } from '@/components/tags/tag-input';
import { Input } from '@/components/ui/input';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type {
    ContactDetails,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    /** The contact to change; leave out to add one. */
    contact?: ContactDetails;
    customFieldLayout: CustomFieldLayoutItem[];
    canChooseCompany: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

type TextField = {
    key: 'first_name' | 'last_name' | 'email' | 'phone';
    label: string;
    type?: 'email' | 'tel';
    autoComplete: string;
    maxLength: number;
};

const nameFields: TextField[] = [
    {
        key: 'first_name',
        label: 'First name',
        autoComplete: 'given-name',
        maxLength: 100,
    },
    {
        key: 'last_name',
        label: 'Last name',
        autoComplete: 'family-name',
        maxLength: 100,
    },
    {
        key: 'email',
        label: 'Email',
        type: 'email',
        autoComplete: 'email',
        maxLength: 255,
    },
    {
        key: 'phone',
        label: 'Phone',
        type: 'tel',
        autoComplete: 'tel',
        maxLength: 40,
    },
];

/**
 * Adds a contact or changes one: name, email, phone, address, custom fields
 * and tags. A contact needs at least a name, an email or a phone number;
 * the server checks it and sends the errors back next to the fields.
 */
export function ContactFormDialog({
    contact,
    customFieldLayout,
    canChooseCompany,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        first_name: contact?.firstName ?? '',
        last_name: contact?.lastName ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        address_line1: contact?.addressLine1 ?? '',
        address_line2: contact?.addressLine2 ?? '',
        locality: contact?.locality ?? '',
        region: contact?.region ?? '',
        postcode: contact?.postcode ?? '',
        country_code: contact?.countryCode ?? '',
        company_id: contact?.company?.id ?? null,
        custom_fields: (contact?.customFields ?? {}) as CustomFieldFormValues,
        tags: contact?.tags.map(({ name }) => name) ?? [],
    });

    const [company, setCompany] = useState<PickedRecord | null>(
        contact?.company
            ? {
                  type: 'contacts.company',
                  id: contact.company.id,
                  title: contact.company.name,
                  detail: null,
              }
            : null,
    );

    // Someone who may not see companies must not change the contact's.
    form.transform(({ company_id, ...data }) =>
        canChooseCompany ? { ...data, company_id } : data,
    );

    function textField(field: TextField) {
        const id = `contact-${field.key}`;
        const error = form.errors[field.key];

        return (
            <FormField
                key={field.key}
                id={id}
                label={field.label}
                error={error}
            >
                <Input
                    {...controlProps(id, error)}
                    type={field.type ?? 'text'}
                    value={form.data[field.key]}
                    onChange={(event) =>
                        form.setData(field.key, event.target.value)
                    }
                    autoComplete={field.autoComplete}
                    maxLength={field.maxLength}
                />
            </FormField>
        );
    }

    return (
        <FormDialog
            title={contact ? `Edit ${contact.displayName}` : 'Add a contact'}
            description="Enter at least a name, an email or a phone number."
            submitLabel={contact ? 'Save' : 'Add contact'}
            isProcessing={form.processing}
            error={errorWithin(form.errors, 'contact')}
            onSubmit={() =>
                form.submit(contact ? update(contact.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {nameFields.map(textField)}
            </div>
            {canChooseCompany && (
                <FormField
                    id="contact-company"
                    label="Company"
                    error={form.errors.company_id}
                    description="Leave empty for a private customer. Invoices go out in the name of the company."
                >
                    <CompanyPicker
                        id="contact-company"
                        value={company}
                        onChange={(picked) => {
                            setCompany(picked);
                            form.setData('company_id', picked?.id ?? null);
                        }}
                        error={form.errors.company_id}
                    />
                </FormField>
            )}
            <AddressFields
                idPrefix="contact"
                values={form.data}
                errors={form.errors}
                onChange={(key, value) => form.setData(key, value)}
            />
            <CustomFieldInputs
                fields={customFieldLayout}
                values={form.data.custom_fields}
                errors={form.errors}
                onChange={(values) => form.setData('custom_fields', values)}
            />
            <FormField
                id="contact-tags"
                label="Tags"
                error={errorWithin(form.errors, 'tags')}
            >
                <TagInput
                    id="contact-tags"
                    value={form.data.tags}
                    onChange={(tags) => form.setData('tags', tags)}
                    error={errorWithin(form.errors, 'tags')}
                />
            </FormField>
        </FormDialog>
    );
}
