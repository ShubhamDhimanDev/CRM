import { Head, Link } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import exportInvoices from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceExportController';
import {
    InvoiceStateBadge,
    isInvoiceState,
} from '@/components/billing/invoice-state-badge';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ExportButton } from '@/components/data-table/export-button';
import { ListCell } from '@/components/data-table/list-cell';
import { ListView } from '@/components/data-table/list-view';
import Heading from '@/components/heading';
import type { InvoicesIndexPageProps, ListRow } from '@/types';

/** The number links to the invoice page; a draft has none yet. */
const renderers: CellRenderers<ListRow> = {
    number: ({ id, cells: { number, contact } }) => (
        <Link
            href={show(id)}
            className="font-medium whitespace-nowrap underline-offset-4 hover:underline"
        >
            {typeof number === 'string' ? number : 'Draft'}
            {typeof number !== 'string' && typeof contact === 'string' && (
                <span className="sr-only"> for {contact}</span>
            )}
        </Link>
    ),
    status: ({ cells: { status } }) => {
        const [state, review] = Array.isArray(status) ? status : [];

        return isInvoiceState(state?.value) ? (
            <InvoiceStateBadge
                state={state.value}
                label={state.label}
                needsReview={review !== undefined}
            />
        ) : (
            <ListCell type="select" value={status} />
        );
    },
};

export default function InvoicesIndex({
    can,
    ...list
}: InvoicesIndexPageProps) {
    return (
        <>
            <Head title="Invoices" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Invoices"
                    description="The invoices you can see. You write a new one on the page of its deal."
                />

                <ListView
                    {...list}
                    url={index.url()}
                    recordsLabel="invoices"
                    renderers={renderers}
                    actions={
                        can.export && (
                            <ExportButton url={exportInvoices.url()} />
                        )
                    }
                />
            </div>
        </>
    );
}

InvoicesIndex.layout = {
    breadcrumbs: [{ title: 'Invoices', href: index() }],
};
