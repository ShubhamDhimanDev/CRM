import { Head, setLayoutProps } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { ErasureOutside } from '@/components/contacts/erasure-outside';
import { ErasureRecords } from '@/components/contacts/erasure-records';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import type { ContactErasedPageProps } from '@/types';

/** What is left of a contact whose personal data was erased (TASK-0152). */
export default function ContactErased({
    contact,
    kept,
}: ContactErasedPageProps) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Contacts', href: index() },
            { title: contact.displayName, href: show(contact.id) },
        ],
    });

    return (
        <>
            <Head title={contact.displayName} />
            <div className="mx-auto w-full max-w-4xl space-y-8 px-4 py-6">
                <Heading
                    title={contact.displayName}
                    description="The personal data of this contact was erased for good."
                />
                <p className="text-sm">
                    Erased on <ListCell type="date" value={contact.erasedAt} />
                </p>

                <section
                    aria-labelledby="erased-kept"
                    className="space-y-3 text-sm"
                >
                    <h2 id="erased-kept" className="text-base font-medium">
                        Documents that stay
                    </h2>
                    {kept.length > 0 ? (
                        <>
                            <p className="text-muted-foreground">
                                They still show the name of the customer,
                                because records of sales have to be kept.
                            </p>
                            <ErasureRecords records={kept} />
                        </>
                    ) : (
                        <p className="text-muted-foreground">None.</p>
                    )}
                </section>

                <ErasureOutside contactId={contact.id} />
            </div>
        </>
    );
}
