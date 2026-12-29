import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { AddressFields } from '@/components/contacts/address-fields';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import { TagInput } from '@/components/tags/tag-input';
import { Input } from '@/components/ui/input';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type {
    CompanyDetails,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    /** The company to change; leave out to add one. */
    company?: CompanyDetails;
    customFieldLayout: CustomFieldLayoutItem[];
    onClose: () => void;
    onReturnFocus: () => void;
};

const fields = [
    { key: 'name', label: 'Name', type: 'text', maxLength: 255 },
    {
        key: 'business_number',
        label: 'Business number',
        type: 'text',
        maxLength: 50,
    },
    { key: 'email', label: 'Email', type: 'email', maxLength: 255 },
    { key: 'phone', label: 'Phone', type: 'tel', maxLength: 40 },
] as const;

/** Adds a company or changes its details, custom fields and tags. */
export function CompanyFormDialog({
    company,
    customFieldLayout,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        name: company?.name ?? '',
        business_number: company?.businessNumber ?? '',
        email: company?.email ?? '',
        phone: company?.phone ?? '',
        address_line1: company?.addressLine1 ?? '',
        address_line2: company?.addressLine2 ?? '',
        locality: company?.locality ?? '',
        region: company?.region ?? '',
        postcode: company?.postcode ?? '',
        country_code: company?.countryCode ?? '',
        custom_fields: (company?.customFields ?? {}) as CustomFieldFormValues,
        tags: company?.tags.map(({ name }) => name) ?? [],
    });

    return (
        <FormDialog
            title={company ? `Edit ${company.name}` : 'Add a company'}
            description="Invoices for its contacts carry this name, business number and address."
            submitLabel={company ? 'Save' : 'Add company'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(company ? update(company.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {fields.map(({ key, label, type, maxLength }) => {
                    const id = `company-${key}`;
                    const error = form.errors[key];

                    return (
                        <FormField
                            key={key}
                            id={id}
                            label={label}
                            error={error}
                        >
                            <Input
                                {...controlProps(id, error)}
                                type={type}
                                value={form.data[key]}
                                required={key === 'name'}
                                maxLength={maxLength}
                                onChange={(event) =>
                                    form.setData(key, event.target.value)
                                }
                            />
                        </FormField>
                    );
                })}
            </div>
            <AddressFields
                idPrefix="company"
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
                id="company-tags"
                label="Tags"
                error={errorWithin(form.errors, 'tags')}
            >
                <TagInput
                    id="company-tags"
                    value={form.data.tags}
                    onChange={(tags) => form.setData('tags', tags)}
                    error={errorWithin(form.errors, 'tags')}
                />
            </FormField>
        </FormDialog>
    );
}
