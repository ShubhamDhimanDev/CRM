import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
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
    onClose: () => void;
    onReturnFocus: () => void;
};

type TextField = {
    key:
        | 'first_name'
        | 'last_name'
        | 'email'
        | 'phone'
        | 'address_line1'
        | 'address_line2'
        | 'locality'
        | 'region'
        | 'postcode'
        | 'country_code';
    label: string;
    type?: 'email' | 'tel';
    autoComplete: string;
    maxLength: number;
    wide?: boolean;
    description?: string;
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

const addressFields: TextField[] = [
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

/**
 * Adds a contact or changes one: name, email, phone, address, custom fields
 * and tags. A contact needs at least a name, an email or a phone number;
 * the server checks it and sends the errors back next to the fields.
 */
export function ContactFormDialog({
    contact,
    customFieldLayout,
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
        custom_fields: (contact?.customFields ?? {}) as CustomFieldFormValues,
        tags: contact?.tags.map(({ name }) => name) ?? [],
    });

    function textField(field: TextField) {
        const id = `contact-${field.key}`;
        const error = form.errors[field.key];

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
                    type={field.type ?? 'text'}
                    value={form.data[field.key]}
                    onChange={(event) =>
                        form.setData(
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
            <fieldset className="grid min-w-0 gap-4 sm:grid-cols-2">
                <legend className="mb-4 text-base font-medium">Address</legend>
                {addressFields.map(textField)}
            </fieldset>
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
