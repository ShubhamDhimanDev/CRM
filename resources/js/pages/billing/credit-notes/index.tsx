import { Head, Link } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteController';
import { exportMethod } from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteDocumentController';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import type { CreditNotesIndexPageProps, ListRow } from '@/types';

/** The number links to the invoice, whose page shows the credit note. */
const renderers: CellRenderers<ListRow> = {
    number: ({ id, cells: { number } }) => (
        <Link
            href={show(id)}
            className="font-medium whitespace-nowrap underline-offset-4 hover:underline"
        >
            {typeof number === 'string' && number}
        </Link>
    ),
};

/** The credit notes of every invoice the user may see (DES-0023). */
export default function CreditNotesIndex({
    can,
    ...list
}: CreditNotesIndexPageProps) {
    return (
        <>
            <Head title="Credit notes" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Credit notes"
                    description="What was taken off invoices. You write a new one on the page of its invoice."
                />

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="credit notes"
                    renderers={renderers}
                    actions={
                        can.export && <ExportButton url={exportMethod.url()} />
                    }
                />
            </div>
        </>
    );
}

CreditNotesIndex.layout = {
    breadcrumbs: [{ title: 'Credit notes', href: index() }],
};
