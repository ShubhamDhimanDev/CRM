import { Head, Link, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import { Eraser, Mail, Pencil, Phone, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { show as showCompany } from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import {
    destroy,
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as erasePersonalData } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactErasureController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RecordEmails } from '@/components/communications/record-emails';
import { ContactDuplicates } from '@/components/contacts/contact-duplicates';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { CustomFieldValues } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import {
    Detail,
    RecordColumn,
    RecordColumns,
    Section,
} from '@/components/record-details';
import { RecordPanels } from '@/components/record-panels/record-panels';
import { RecordTasks } from '@/components/tasks/record-tasks';
import { RecordTimeline } from '@/components/timeline/record-timeline';
import { Button } from '@/components/ui/button';
import { addressLines } from '@/lib/contact-merge';
import type { ContactShowPageProps } from '@/types';

export default function ContactShow({
    contact,
    duplicates,
    panels,
    customFieldLayout,
    can,
}: ContactShowPageProps) {
    const [dialog, setDialog] = useState<'edit' | 'delete' | null>(null);
    const editButton = useRef<HTMLButtonElement>(null);
    const deleteButton = useRef<HTMLButtonElement>(null);
    const deleteForm = useForm({});
    const address = addressLines(contact);
    // Contacts also work while the Activities module is off.
    const hasActivities = usePage().props.modules?.includes('activities');

    setLayoutProps({
        breadcrumbs: [
            { title: 'Contacts', href: index() },
            { title: contact.displayName, href: show(contact.id) },
        ],
    });

    return (
        <>
            <Head title={contact.displayName} />
            <div className="w-full max-w-[110rem] space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title={contact.displayName}
                        description={
                            contact.owner
                                ? `Owner: ${contact.owner.name}`
                                : 'No owner'
                        }
                    />
                    <div className="flex flex-wrap gap-2">
                        {can.update && (
                            <Button
                                ref={editButton}
                                variant="outline"
                                size="sm"
                                onClick={() => setDialog('edit')}
                            >
                                <Pencil aria-hidden="true" />
                                Edit
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                ref={deleteButton}
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    deleteForm.clearErrors();
                                    setDialog('delete');
                                }}
                            >
                                <Trash2 aria-hidden="true" />
                                Delete
                            </Button>
                        )}
                        {can.erase && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={erasePersonalData(contact.id)}>
                                    <Eraser aria-hidden="true" />
                                    Erase personal data
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {duplicates.length > 0 && (
                    <ContactDuplicates
                        contactId={contact.id}
                        duplicates={duplicates}
                    />
                )}

                <RecordColumns>
                    <RecordColumn>
                        <Section id="contact-details" title="Details">
                            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                                <Detail label="Email">
                                    {contact.email ? (
                                        <a
                                            href={`mailto:${contact.email}`}
                                            className="inline-flex items-center gap-1 underline-offset-4 hover:underline"
                                        >
                                            <Mail
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            {contact.email}
                                        </a>
                                    ) : (
                                        <ListCell type="text" value={null} />
                                    )}
                                </Detail>
                                <Detail label="Phone">
                                    {contact.phone ? (
                                        <a
                                            href={`tel:${contact.phoneE164 ?? contact.phone}`}
                                            className="inline-flex items-center gap-1 underline-offset-4 hover:underline"
                                        >
                                            <Phone
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            {contact.phone}
                                        </a>
                                    ) : (
                                        <ListCell type="text" value={null} />
                                    )}
                                </Detail>
                                <Detail label="Address">
                                    {address.length > 0 ? (
                                        <address className="not-italic">
                                            {address.map((line) => (
                                                <span
                                                    key={line}
                                                    className="block"
                                                >
                                                    {line}
                                                </span>
                                            ))}
                                        </address>
                                    ) : (
                                        <ListCell type="text" value={null} />
                                    )}
                                </Detail>
                                {contact.company && (
                                    <Detail label="Company">
                                        {can.viewCompany ? (
                                            <Link
                                                href={showCompany(
                                                    contact.company.id,
                                                )}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {contact.company.name}
                                            </Link>
                                        ) : (
                                            contact.company.name
                                        )}
                                    </Detail>
                                )}
                                <Detail label="Team">
                                    <ListCell
                                        type="text"
                                        value={contact.team?.name ?? null}
                                    />
                                </Detail>
                                <Detail label="Added">
                                    <ListCell
                                        type="date"
                                        value={contact.createdAt}
                                    />
                                </Detail>
                                <Detail label="Tags">
                                    <ListCell
                                        type="multi"
                                        value={contact.tags.map(
                                            ({ name, colour }) => ({
                                                label: name,
                                                colour,
                                            }),
                                        )}
                                    />
                                </Detail>
                            </dl>
                        </Section>

                        {customFieldLayout.length > 0 && (
                            <CustomFieldValues
                                fields={customFieldLayout}
                                values={contact.customFields}
                            />
                        )}

                        <RecordPanels panels={panels} />
                    </RecordColumn>
                    {hasActivities && (
                        <RecordColumn>
                            <RecordTasks
                                key={`tasks-${contact.id}`}
                                record={{
                                    type: 'contacts.contact',
                                    id: contact.id,
                                    title: contact.displayName,
                                    detail: null,
                                }}
                            />
                            <RecordEmails
                                key={`emails-${contact.id}`}
                                record={{
                                    type: 'contacts.contact',
                                    id: contact.id,
                                }}
                            />
                            <RecordTimeline
                                key={`timeline-${contact.id}`}
                                record={{
                                    type: 'contacts.contact',
                                    id: contact.id,
                                }}
                            />
                        </RecordColumn>
                    )}
                </RecordColumns>
            </div>

            {dialog === 'edit' && (
                <ContactFormDialog
                    contact={contact}
                    customFieldLayout={customFieldLayout}
                    canChooseCompany={can.chooseCompany}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}

            {dialog === 'delete' && (
                <FormDialog
                    title={`Delete ${contact.displayName}?`}
                    description="The contact disappears from lists and searches. After 30 days its personal data is erased for good."
                    submitLabel="Delete contact"
                    isDestructive
                    isProcessing={deleteForm.processing}
                    error={
                        (deleteForm.errors as Record<string, string>).contact
                    }
                    onSubmit={() =>
                        deleteForm.submit(destroy(contact.id), {
                            preserveScroll: true,
                        })
                    }
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => deleteButton.current?.focus()}
                />
            )}
        </>
    );
}
