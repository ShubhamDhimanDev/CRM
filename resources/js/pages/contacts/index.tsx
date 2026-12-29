import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import exportContacts from '@/actions/App/Modules/Contacts/Http/Controllers/ContactExportController';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import { ImportButton } from '@/components/imports/import-button';
import { Button } from '@/components/ui/button';
import type { ContactsIndexPageProps, ListRow } from '@/types';

/** The name links to the contact page. */
const renderers: CellRenderers<ListRow> = {
    display_name: (row) => (
        <Link
            href={show(row.id)}
            className="font-medium underline-offset-4 hover:underline"
        >
            <ListCell type="text" value={row.cells.display_name} />
        </Link>
    ),
};

export default function ContactsIndex({
    customFieldLayout,
    can,
    importer,
    ...list
}: ContactsIndexPageProps) {
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    const addAction = can.create ? (
        <Button size="sm" onClick={() => setIsAdding(true)}>
            <Plus aria-hidden="true" />
            Add contact
        </Button>
    ) : undefined;

    return (
        <>
            <Head title="Contacts" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title="Contacts"
                        description="The people and businesses you work with."
                    />
                    <div className="flex flex-wrap gap-2">
                        {importer && <ImportButton importer={importer} />}
                        {can.create && (
                            <Button
                                ref={addButton}
                                onClick={() => setIsAdding(true)}
                            >
                                <Plus aria-hidden="true" />
                                Add contact
                            </Button>
                        )}
                    </div>
                </div>

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="contacts"
                    renderers={renderers}
                    actions={
                        can.export && (
                            <ExportButton url={exportContacts.url()} />
                        )
                    }
                    emptyAction={addAction}
                />
            </div>

            {isAdding && (
                <ContactFormDialog
                    customFieldLayout={customFieldLayout}
                    canChooseCompany={can.chooseCompany}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}

ContactsIndex.layout = {
    breadcrumbs: [{ title: 'Contacts', href: index() }],
};
