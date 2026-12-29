import { Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    addContact,
    removeContact,
} from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { show } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RowActions } from '@/components/admin/row-actions';
import { ContactPicker } from '@/components/contacts/contact-picker';
import { Section } from '@/components/record-details';
import type { PickedRecord } from '@/components/record-picker';
import { Button } from '@/components/ui/button';
import { errorWithin } from '@/lib/form-errors';
import type { CompanyContact, CompanyShowPageProps } from '@/types';

/** The people of a company the user can see. */
export function CompanyContacts({
    company,
    contacts,
}: Pick<CompanyShowPageProps, 'company' | 'contacts'>) {
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <Section id="company-contacts" title="Contacts">
            {contacts.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No contacts you can see.
                </p>
            ) : (
                <ul className="divide-y panel" aria-label="Contacts">
                    {contacts.rows.map((contact) => (
                        <ContactRow
                            key={contact.id}
                            companyId={company.id}
                            companyName={company.name}
                            contact={contact}
                            onGone={() => addButton.current?.focus()}
                        />
                    ))}
                </ul>
            )}
            {contacts.total > contacts.rows.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {contacts.rows.length} of {contacts.total} contacts.
                </p>
            )}
            <Button
                ref={addButton}
                variant="outline"
                size="sm"
                onClick={() => setIsAdding(true)}
            >
                <Plus aria-hidden="true" />
                Add a contact
            </Button>
            {isAdding && (
                <AddContactDialog
                    companyId={company.id}
                    companyName={company.name}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </Section>
    );
}

function ContactRow({
    companyId,
    companyName,
    contact,
    onGone,
}: {
    companyId: number;
    companyName: string;
    contact: CompanyContact;
    onGone: () => void;
}) {
    const [isRemoving, setIsRemoving] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});

    return (
        <li className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
            <div className="min-w-0">
                <Link
                    href={show(contact.id)}
                    className="font-medium break-words underline-offset-4 hover:underline"
                >
                    {contact.displayName}
                </Link>
                <p className="break-words text-muted-foreground">
                    {[contact.phone, contact.email].filter(Boolean).join(' · ')}
                </p>
            </div>
            {contact.canUpdate && (
                <RowActions
                    label={`Actions for ${contact.displayName}`}
                    triggerRef={menuButton}
                    actions={[
                        {
                            label: 'Take out of the company',
                            onSelect: () => setIsRemoving(true),
                            isDestructive: true,
                        },
                    ]}
                />
            )}
            {isRemoving && (
                <FormDialog
                    title={`Take ${contact.displayName} out of ${companyName}?`}
                    description="The contact stays. New invoices for them no longer go to this company; those already issued do not change."
                    submitLabel="Take out"
                    isDestructive
                    isProcessing={form.processing}
                    error={errorWithin(form.errors, 'contact')}
                    onSubmit={() =>
                        form.submit(
                            removeContact({
                                company: companyId,
                                contact: contact.id,
                            }),
                            {
                                preserveScroll: true,
                                onSuccess: () => setIsRemoving(false),
                            },
                        )
                    }
                    onClose={() => setIsRemoving(false)}
                    onReturnFocus={() =>
                        menuButton.current?.isConnected
                            ? menuButton.current.focus()
                            : onGone()
                    }
                />
            )}
        </li>
    );
}

function AddContactDialog({
    companyId,
    companyName,
    onClose,
    onReturnFocus,
}: {
    companyId: number;
    companyName: string;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const [contact, setContact] = useState<PickedRecord | null>(null);
    const form = useForm({ contact_id: null as number | null });
    const error =
        form.errors.contact_id ??
        errorWithin(form.errors, 'contact') ??
        errorWithin(form.errors, 'company_id');

    return (
        <FormDialog
            title={`Add a contact to ${companyName}`}
            description="A contact of another company moves to this one. Add new people under Contacts first."
            submitLabel="Add contact"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(addContact(companyId), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="company-add-contact" label="Contact" error={error}>
                <ContactPicker
                    id="company-add-contact"
                    value={contact}
                    onChange={(picked) => {
                        setContact(picked);
                        form.setData('contact_id', picked?.id ?? null);
                    }}
                    error={error}
                />
            </FormField>
        </FormDialog>
    );
}
